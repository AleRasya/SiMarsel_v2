<?php

namespace App\Services\Markaz;

use App\Exceptions\InvalidMarkazTransactionException;
use App\Exceptions\MarkazApiException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\MarkazSyncRequest;
use App\Models\Platform;
use App\Services\NotificationService;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Throwable;

class MarkazNotificationService
{
    private const ERROR_CODES = [
        'connection_failed', 'http_error', 'request_busy', 'unit_busy', 'local_rate_limit',
        'invalid_execution_configuration', 'token_missing_or_expired', 'token_rejected', 'invalid_payload',
        'invalid_token', 'invalid_base_url', 'invalid_timeout_configuration', 'invalid_downloader',
        'invalid_json', 'invalid_envelope', 'invalid_pagination', 'inconsistent_pagination', 'unknown_platform',
        'database_error', 'job_terminated', 'unknown_error',
    ];

    // Outlives the one-year SyncMarkazHistoryUnit horizon; keys are removed as soon as the process is summarized.
    private const PROCESS_TTL = 31536000 + 604800;

    /**
     * Groups the units one dispatcher queues into a sync process. The alert goes out once, when the
     * last unit of the process finishes (success or failure), with the final failed-unit count.
     * Pending starts at 1 as a dispatcher hold so a fast unit cannot finish the process mid-dispatch.
     * A second call for a process that is still running is skipped, so it cannot reset the first one's state.
     *
     * @param  Closure(Closure(SyncMarkazUnit): void): mixed  $dispatch  receives a queue callback
     */
    public function trackProcess(string $key, Closure $dispatch): mixed
    {
        $cache = $this->cache();
        $prefix = 'markaz:process:'.$key;
        if (! $cache->add($prefix.':pending', 1, self::PROCESS_TTL)) {
            return null;
        }
        $cache->put($prefix.':units', [], self::PROCESS_TTL);

        try {
            return $dispatch(function (SyncMarkazUnit $job) use ($cache, $key, $prefix) {
                $job->processKey = $key;
                // Single writer: only this dispatcher appends, and nothing reads the list before the hold is released.
                $cache->put($prefix.':units', [...$cache->get($prefix.':units', []), $this->jobUnit($job)], self::PROCESS_TTL);
                $cache->increment($prefix.':pending');
                try {
                    Bus::dispatch($job);
                } catch (Throwable $exception) {
                    // A sync-queue job may already have finished itself; the per-run guard prevents a double count.
                    $this->unitFinished($key, $job->runId);
                    throw $exception;
                }
            });
        } finally {
            $this->unitFinished($key);
        }
    }

    public function unitFinished(?string $key, ?string $runId = null): void
    {
        // Manual requests finish through MarkazManualRequestService, which owns their unit statuses.
        if ($key === null || str_starts_with($key, 'manual:')) {
            return;
        }
        $prefix = 'markaz:process:'.$key;
        // Already summarized or expired (e.g. queue:retry of a failed job later): nothing left to count.
        if (! $this->cache()->has($prefix.':pending')) {
            return;
        }
        if ($runId !== null && ! $this->cache()->add($prefix.':done:'.$runId, true, self::PROCESS_TTL)) {
            return;
        }
        if ($this->cache()->decrement($prefix.':pending') === 0) {
            $this->summarizeProcess($key);
        }
    }

    public function unitFailed(SyncMarkazUnit $job, ?Throwable $exception): void
    {
        $unit = $this->jobUnit($job);
        if ($job->processKey === null) {
            // Jobs queued before process tracking existed: alert for this unit alone.
            if ($job->requestUnitId === null) {
                $this->sendFailedSummary('unit:'.$job->runId, collect([(object) $unit]), $this->errorCode($exception));
            }

            return;
        }
        $prefix = 'markaz:process:'.$job->processKey;
        if (! str_starts_with($job->processKey, 'manual:') && ! $this->cache()->has($prefix.':pending')) {
            return;
        }
        $this->cache()->add($prefix.':error', $this->errorCode($exception), self::PROCESS_TTL);
        $this->cache()->put($prefix.':failed:'.$this->unitKey($unit), true, self::PROCESS_TTL);
        $this->unitFinished($job->processKey, $job->runId);
    }

    public function manualRequestFinished(int $requestId): void
    {
        $request = MarkazSyncRequest::with('units')->find($requestId);
        if (! $request) {
            return;
        }
        $failed = $request->units->where('status', 'failed')
            ->map(fn ($unit) => (object) [
                'platform_id' => $request->platform_id, 'sync_type' => $unit->dataset,
                'date_from' => $unit->date_from->toDateString(), 'date_to' => $unit->date_to->toDateString(),
            ])
            ->sortBy(fn ($unit) => $this->unitKey($unit))->values();
        $prefix = 'markaz:process:manual:'.$requestId;
        $this->sendFailedSummary('manual:'.$requestId, $failed, $this->cache()->get($prefix.':error'));
        $this->cache()->forget($prefix.':error');
        $failed->each(fn ($unit) => $this->cache()->forget($prefix.':failed:'.$this->unitKey($unit)));
    }

    private function summarizeProcess(string $key): void
    {
        $cache = $this->cache();
        $prefix = 'markaz:process:'.$key;
        $units = collect($cache->get($prefix.':units', []))->map(fn ($unit) => (object) $unit);
        if ($units->isEmpty()) {
            return;
        }
        // Each job reports its own final result (failed() sets the flag; handle() only returns after a success),
        // so the summary never reads SyncLogs that an overlapping process for the same unit may have written.
        $failed = $units
            ->filter(fn ($unit) => $cache->has($prefix.':failed:'.$this->unitKey($unit)))
            ->unique(fn ($unit) => $this->unitKey($unit))
            ->sortBy(fn ($unit) => $this->unitKey($unit))->values();
        $this->sendFailedSummary($key, $failed, $cache->get($prefix.':error'));
        foreach ($units as $unit) {
            $cache->forget($prefix.':failed:'.$this->unitKey($unit));
            $cache->forget($prefix.':done:'.$unit->run_id);
        }
        foreach (['pending', 'units', 'error'] as $suffix) {
            $cache->forget($prefix.':'.$suffix);
        }
    }

    private function sendFailedSummary(string $processKey, Collection $units, ?string $errorCode): void
    {
        if (! config('notifications.enabled') || $units->isEmpty()) {
            return;
        }

        $platforms = Platform::query()->whereKey($units->pluck('platform_id'))->pluck('name', 'id');
        $unitPayload = $units->map(fn ($unit) => [
            'platform_id' => (int) $unit->platform_id,
            'platform_name' => $platforms[$unit->platform_id] ?? null,
            'dataset' => $unit->sync_type,
            'date_from' => $unit->date_from,
            'date_to' => $unit->date_to,
        ])->all();
        $day = fn (?string $date) => $date ? Carbon::parse($date)->locale('id')->translatedFormat('j M Y') : null;
        $unitNames = collect($unitPayload)->map(fn ($unit) => trim(($unit['platform_name'] ?? 'Platform '.$unit['platform_id']).' ('.$unit['dataset'].') '
            .($unit['date_from'] === $unit['date_to'] ? $day($unit['date_from']) : $day($unit['date_from']).' s.d. '.$day($unit['date_to']))));

        // One alert per sync process: a second process on the same day that fails gets its own alert.
        app(NotificationService::class)->send($this->authorizedAccountIds(), 'markaz.sync_failed', [
            'title' => 'Sinkronisasi Markaz gagal: '.$units->count().' unit',
            'body' => $unitNames->implode(', '),
            'action_url' => '/markaz',
            'subject' => ['type' => 'markaz', 'id' => (int) $units->first()->platform_id, 'label' => 'Sinkronisasi Markaz'],
            'error_code' => $errorCode ?? 'unknown_error',
            'failed_units_count' => $units->count(),
            'units' => $unitPayload,
            'date' => now('Asia/Jakarta')->toDateString(),
        ], dedupeKey: 'markaz.fail:'.$processKey);
    }

    private function jobUnit(SyncMarkazUnit $job): array
    {
        return [
            'platform_id' => $job->platformId, 'sync_type' => $job->dataset,
            'date_from' => Carbon::parse($job->from)->toDateString(), 'date_to' => Carbon::parse($job->to)->toDateString(),
            'run_id' => $job->runId,
        ];
    }

    private function unitKey(object|array $unit): string
    {
        $unit = (object) $unit;

        return $unit->platform_id.':'.$unit->sync_type.':'.$unit->date_from.':'.$unit->date_to;
    }

    private function cache(): Repository
    {
        return app(MarkazExecutionGuard::class)->cache();
    }

    public function sendTokenExpiring(): void
    {
        if (! config('notifications.enabled') || ! config('notifications.reminders_enabled')) {
            return;
        }

        $token = MarkazApiToken::query()->latest('id')->first();
        if (! $token || $token->expires_at === null || $token->expires_at->gt(now()->addDays(3))) {
            return;
        }

        $date = now('Asia/Jakarta')->toDateString();
        $state = $token->expires_at->lte(now()) ? 'expired' : 'expiring';
        app(NotificationService::class)->send($this->authorizedAccountIds(), 'markaz.token_expiring', [
            'title' => $state === 'expired' ? 'Token Markaz kedaluwarsa' : 'Token Markaz segera kedaluwarsa',
            'body' => 'Berlaku sampai '.$token->expires_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y'),
            'action_url' => '/markaz',
            'subject' => ['type' => 'markaz', 'id' => $token->id, 'label' => 'Token Markaz'],
            'token_id' => $token->id,
            'expires_at' => $token->expires_at->toIso8601String(),
            'state' => $state,
        ], dedupeKey: 'markaz.token:'.$token->id.':'.$date);
    }

    private function authorizedAccountIds(): array
    {
        return Account::query()->where('is_active', true)->with('role')->get()
            ->filter(fn (Account $account) => Gate::forUser($account)->allows('manage-markaz-integration'))
            ->modelKeys();
    }

    private function errorCode(?Throwable $exception): string
    {
        $code = match (true) {
            $exception instanceof MarkazApiException => in_array($exception->reason, ['invalid_json', 'invalid_envelope', 'invalid_pagination', 'inconsistent_pagination'], true)
                ? 'invalid_payload'
                : $exception->reason,
            $exception instanceof QueryException => 'database_error',
            $exception instanceof InvalidMarkazTransactionException, $exception instanceof InvalidArgumentException => 'invalid_payload',
            $exception === null => 'job_terminated',
            default => 'unknown_error',
        };

        return in_array($code, self::ERROR_CODES, true) ? $code : 'unknown_error';
    }
}
