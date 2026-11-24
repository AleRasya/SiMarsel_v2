<?php

namespace App\Services\Markaz;

use App\Exceptions\MarkazApiException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\SyncLog;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class MarkazIntegrationService
{
    public function __construct(private readonly MarkazApiClient $client, private readonly MarkazExecutionGuard $guard) {}

    public function tokenStatus(): array
    {
        $active = MarkazApiToken::latest('id')->first();
        $check = $this->guard->cache()->get('markaz:last-token-check');
        $matches = $active !== null && isset($check['fingerprint']) && hash_equals($check['fingerprint'], hash('sha256', $active->token));

        return [
            'state' => $active === null ? 'missing' : ($active->expires_at->isPast() ? 'expired' : ($active->expires_at->lte(now()->addDays(3)) ? 'expiring' : 'active')),
            'expires_at' => $active?->expires_at?->toIso8601String(),
            'last_check' => $check === null ? null : [
                'status' => $check['status'], 'checked_at' => $check['checked_at'],
                'reason' => $check['reason'], 'applies_to_active_token' => $matches,
            ],
            'scheduler_enabled' => (bool) config('markaz.enabled'),
            'configured' => filled(config('markaz.base_url')),
        ];
    }

    public function replaceToken(#[\SensitiveParameter] string $token, string $expiresAt, int $platformId): void
    {
        $lock = $this->guard->cache()->lock('markaz:token-management', 75);
        if (! $lock->get()) {
            throw new MarkazApiException('token_update_busy', retryAfterSeconds: 5);
        }
        try {
            $platform = Platform::findOrFail($platformId);
            try {
                $this->client->downloader($platform->slug, now('Asia/Jakarta')->toDateString(), $token);
            } catch (MarkazApiException $exception) {
                $this->recordCheck($token, 'failed', $exception->reason);
                if ($exception->httpStatus === 401 || $exception->httpStatus === 403) {
                    throw ValidationException::withMessages(['token' => 'Token ditolak Markaz. Periksa token dan coba lagi. Token aktif sebelumnya tidak diubah.']);
                }
                if ($exception->reason === 'unknown_platform') {
                    throw ValidationException::withMessages(['platform_id' => 'Platform ini belum dikenali Markaz. Pilih platform lain atau periksa master platform.']);
                }
                throw $exception;
            }
            DB::transaction(function () use ($token, $expiresAt) {
                MarkazApiToken::query()->delete();
                MarkazApiToken::create(['token' => $token, 'expires_at' => CarbonImmutable::parse($expiresAt, 'Asia/Jakarta')->endOfDay()]);
            });
            $this->recordCheck($token, 'success', null);
        } finally {
            $lock->release();
        }
    }

    private function recordCheck(#[\SensitiveParameter] string $token, string $status, ?string $reason): void
    {
        $this->guard->cache()->put('markaz:last-token-check', [
            'fingerprint' => hash('sha256', $token), 'status' => $status, 'reason' => $reason, 'checked_at' => now()->toIso8601String(),
        ], now()->addDays(30));
    }

    public function enqueueResync(int $platformId, string $dataset, string $from, string $to): array
    {
        $this->guard->assertSharedConfiguration(requireWorker: false);
        $token = MarkazApiToken::latest('id')->first();
        if ($token === null || $token->expires_at->isPast()) {
            throw ValidationException::withMessages(['integration' => 'Simpan token aktif sebelum menarik ulang data.']);
        }
        Platform::findOrFail($platformId);
        $cycle = CarbonImmutable::now('Asia/Jakarta')->startOfHour()->toIso8601String();
        $queued = $skipped = 0;
        foreach ($dataset === 'both' ? ['transaction', 'downloader'] : [$dataset] as $type) {
            $end = CarbonImmutable::parse($to, 'Asia/Jakarta');
            for ($start = CarbonImmutable::parse($from, 'Asia/Jakarta'); $start <= $end; $start = $unitEnd->addDay()) {
                $unitEnd = $type === 'transaction' ? $start : $start->addDays(365)->min($end);
                $job = new SyncMarkazUnit($platformId, $type, $start->toDateString(), $unitEnd->toDateString(), $cycle, 'manual');
                $job->onQueue('markaz-manual');
                $unique = app(UniqueLock::class);
                if (! $unique->acquire($job)) {
                    $skipped++;

                    continue;
                }
                try {
                    // Unique reservation is acquired explicitly before Bus::dispatch.
                    Bus::dispatch($job);
                } catch (Throwable $exception) {
                    $unique->release($job);
                    throw $exception;
                }
                $queued++;
            }
        }

        return ['queued' => $queued, 'already_queued' => $skipped];
    }

    public function monitoring(array $filters): LengthAwarePaginator
    {
        return SyncLog::with('platform:id,name')->whereIn('sync_type', ['transaction', 'downloader'])
            ->when($filters['platform_id'] ?? null, fn ($query, $id) => $query->where('platform_id', $id))
            ->when($filters['dataset'] ?? null, fn ($query, $dataset) => $query->where('sync_type', $dataset))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest('id')->paginate(20);
    }

    public function queueStatus(): array
    {
        $last = SyncLog::where('status', 'success')->whereIn('sync_type', ['transaction', 'downloader'])->orderByDesc('finished_at')->first();
        $queue = DB::connection(config('queue.connections.markaz.connection'))->table('jobs')->whereIn('queue', ['markaz-sync', 'markaz-manual', 'markaz-reconcile', 'markaz-backfill']);

        return ['pending' => (clone $queue)->whereNull('reserved_at')->count(),
            'processing' => (clone $queue)->whereNotNull('reserved_at')->count(),
            'last_success_at' => $last?->finished_at?->toIso8601String()];
    }
}
