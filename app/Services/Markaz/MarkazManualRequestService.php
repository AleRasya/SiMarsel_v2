<?php

namespace App\Services\Markaz;

use App\Exceptions\MarkazApiException;
use App\Exceptions\MarkazManualDispatchException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\MarkazApiToken;
use App\Models\MarkazSyncRequest;
use App\Models\MarkazSyncRequestUnit;
use App\Models\Platform;
use App\Models\SyncLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class MarkazManualRequestService
{
    public function create(int $platformId, int $accountId, string $dataset, string $from, string $to): MarkazSyncRequest
    {
        $guard = app(MarkazExecutionGuard::class);
        $guard->assertSharedConfiguration(requireWorker: false);
        $queueConnection = DB::connection(config('queue.connections.markaz.connection'));
        if ($queueConnection->getName() !== (new MarkazSyncRequest)->getConnection()->getName()) {
            throw new MarkazApiException('invalid_execution_configuration');
        }
        $start = CarbonImmutable::parse($from, 'Asia/Jakarta');
        $end = CarbonImmutable::parse($to, 'Asia/Jakarta');
        if ($start > $end || $start->diffInDays($end) >= 7 || ! in_array($dataset, ['transaction', 'downloader', 'both'], true)) {
            throw ValidationException::withMessages(['date_to' => 'Manual resync maksimal 7 hari kalender, termasuk tanggal mulai dan akhir. Backfill besar dijalankan melalui command developer pada 01.00–04.00 WIB.']);
        }
        $token = MarkazApiToken::latest('id')->first();
        if ($token === null) {
            throw ValidationException::withMessages(['integration' => 'Simpan token aktif sebelum menarik ulang data.']);
        }
        if ($token->expires_at->isPast()) {
            throw ValidationException::withMessages(['integration' => 'Token Markaz kedaluwarsa. Perbarui token sebelum menarik ulang data.']);
        }
        // The scheduler normally does this every minute; doing it here too keeps a stuck request from blocking
        // the platform while the scheduler is late or stopped.
        $this->expire();
        $request = DB::transaction(function () use ($platformId, $accountId, $dataset, $start, $end) {
            // All callers serialize on the existing platform row before checking active requests.
            Platform::whereKey($platformId)->lockForUpdate()->firstOrFail();
            $active = MarkazSyncRequest::where('platform_id', $platformId)->whereIn('status', MarkazSyncRequest::ACTIVE_STATUSES)->first();
            if ($active) {
                throw ValidationException::withMessages(['platform_id' => 'Platform ini masih memiliki permintaan aktif #'.$active->id.'. Lihat daftar permintaan.']);
            }
            $request = MarkazSyncRequest::create(['platform_id' => $platformId, 'requested_by' => $accountId,
                'dataset' => $dataset, 'date_from' => $start, 'date_to' => $end,
                'cycle_at' => CarbonImmutable::now('Asia/Jakarta')->startOfHour(), 'status' => 'queued']);
            foreach ($dataset === 'both' ? ['transaction', 'downloader'] : [$dataset] as $type) {
                for ($day = $start; $day <= $end; $day = $unitEnd->addDay()) {
                    $unitEnd = $type === 'transaction' ? $day : $end;
                    $request->units()->create(['dataset' => $type, 'date_from' => $day, 'date_to' => $unitEnd, 'status' => 'queued']);
                }
            }

            return $request;
        });
        // Persisted units are an outbox. A scheduler retries dispatch after infrastructure failures.
        try {
            $this->dispatchPending($request->id);
        } catch (\Throwable $exception) {
            throw new MarkazManualDispatchException($request->id, $exception);
        }

        return $request->fresh();
    }

    public function dispatchPending(?int $requestId = null): void
    {
        $this->expire();
        MarkazSyncRequestUnit::where('status', 'queued')->whereNull('dispatched_at')
            ->when($requestId, fn ($query) => $query->where('request_id', $requestId))
            ->orderBy('id')->limit(100)->get(['id', 'request_id'])->each(function ($pending) {
                DB::transaction(function () use ($pending) {
                    $request = MarkazSyncRequest::whereKey($pending->request_id)->lockForUpdate()->firstOrFail();
                    $unit = MarkazSyncRequestUnit::whereKey($pending->id)->lockForUpdate()->firstOrFail();
                    if ($unit->status !== 'queued' || $unit->dispatched_at !== null || ! in_array($request->status, MarkazSyncRequest::ACTIVE_STATUSES, true)) {
                        return;
                    }
                    app(MarkazExecutionGuard::class)->assertSharedConfiguration(requireWorker: false);
                    if (DB::connection(config('queue.connections.markaz.connection'))->getName() !== $request->getConnection()->getName()) {
                        throw new MarkazApiException('invalid_execution_configuration');
                    }
                    $job = new SyncMarkazUnit($request->platform_id, $unit->dataset, $unit->date_from->toDateString(), $unit->date_to->toDateString(), $request->cycle_at->toIso8601String(), 'manual', requestUnitId: $unit->id);
                    $job->deadline = $request->created_at->addHours(6)->timestamp;
                    $job->processKey = 'manual:'.$request->id;
                    $job->onQueue('markaz-manual')->beforeCommit();
                    // The unit row lock + dispatched_at and database queue push commit atomically.
                    // This avoids a cache reservation blocking a never-dispatched persisted unit.
                    Bus::dispatch($job);
                    $unit->update(['dispatched_at' => now()]);
                });
            });
    }

    public function started(int $unitId, SyncLog $log): void
    {
        $this->change($unitId, function ($request, $unit) use ($log) {
            if (in_array($unit->status, ['success', 'failed'], true)) {
                throw new \InvalidArgumentException('Manual resync unit already closed.');
            }
            $this->closeLogs($unit);
            $log->update(['request_unit_id' => $unit->id]);
            $unit->update(['status' => 'running', 'started_at' => now(), 'finished_at' => null]);
        });
    }

    public function succeeded(int $unitId): void
    {
        $this->change($unitId, function ($request, $unit) {
            if ($unit->status !== 'success' && $unit->status !== 'failed') {
                $unit->update(['status' => 'success', 'finished_at' => now()]);
            }
        });
    }

    public function failed(int $unitId): void
    {
        $this->change($unitId, function ($request, $unit) {
            if (! in_array($unit->status, ['success', 'failed'], true)) {
                $this->closeLogs($unit);
                $unit->update(['status' => 'failed', 'finished_at' => now()]);
            }
        });
    }

    public function retrying(int $unitId): void
    {
        $this->change($unitId, function ($request, $unit) {
            if ($unit->status === 'running') {
                $unit->update(['status' => 'queued']);
            }
        });
    }

    private function closeLogs(MarkazSyncRequestUnit $unit): void
    {
        foreach ($unit->logs()->where('status', 'running')->get() as $log) {
            $log->update(['status' => $log->records_fetched > 0 ? 'partial' : 'failed', 'finished_at' => now(), 'error_message' => 'reason=job_terminated']);
        }
    }

    private function change(int $unitId, \Closure $callback): void
    {
        $parentId = MarkazSyncRequestUnit::whereKey($unitId)->value('request_id');
        if ($parentId === null) {
            return;
        }
        $closed = DB::transaction(function () use ($unitId, $parentId, $callback) {
            $request = MarkazSyncRequest::whereKey($parentId)->lockForUpdate()->firstOrFail();
            $wasOpen = in_array($request->status, MarkazSyncRequest::ACTIVE_STATUSES, true);
            $unit = MarkazSyncRequestUnit::whereKey($unitId)->lockForUpdate()->firstOrFail();
            $callback($request, $unit);
            $statuses = $request->units()->pluck('status');
            $open = $statuses->intersect(['queued', 'running'])->isNotEmpty();
            $success = $statuses->filter(fn ($status) => $status === 'success')->count();
            $started = $request->started_at ?? $request->units()->whereNotNull('started_at')->min('started_at');
            $request->update(['status' => $open ? ($started ? 'running' : 'queued') : ($success === $statuses->count() ? 'success' : ($success ? 'partial' : 'failed')),
                'started_at' => $started, 'finished_at' => $open ? null : ($request->finished_at ?? now())]);

            return $wasOpen && ! $open;
        });
        if ($closed) {
            // The whole request is one sync process: one alert after its last unit, with the final failed count.
            try {
                app(MarkazNotificationService::class)->manualRequestFinished($parentId);
            } catch (\Throwable $exception) {
                Log::warning('Markaz failure notification could not be sent.', ['exception' => $exception::class]);
            }
        }
    }

    public function expire(): void
    {
        // Queued work expires at the existing six-hour deadline. Running work gets its timeout grace.
        MarkazSyncRequestUnit::whereIn('status', ['queued', 'running'])
            ->whereHas('request', fn ($query) => $query->where('created_at', '<=', now()->subHours(6)))
            ->where(fn ($query) => $query->where('status', 'queued')->orWhere('started_at', '<=', now()->subSeconds(960)))
            ->orderBy('id')->chunkById(100, fn ($units) => $units->each(fn ($unit) => $this->change($unit->id, function ($request, $locked) {
                if (in_array($locked->status, ['queued', 'running'], true) && $request->created_at <= now()->subHours(6)
                    && ($locked->status === 'queued' || $locked->started_at <= now()->subSeconds(960))) {
                    $this->closeLogs($locked);
                    $locked->update(['status' => 'failed', 'finished_at' => now()]);
                    // Status and history stay as a failure; this only lets the UI say why it ended.
                    $request->update(['expired_at' => $request->expired_at ?? now()]);
                }
            })));
    }
}
