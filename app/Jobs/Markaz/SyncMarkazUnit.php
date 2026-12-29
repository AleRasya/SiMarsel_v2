<?php

namespace App\Jobs\Markaz;

use App\Exceptions\InvalidMarkazTransactionException;
use App\Exceptions\MarkazApiException;
use App\Models\MarkazSyncRequestUnit;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Services\Markaz\DashboardSnapshotPublisher;
use App\Services\Markaz\DownloaderSyncResult;
use App\Services\Markaz\DownloaderSyncService;
use App\Services\Markaz\MarkazExecutionGuard;
use App\Services\Markaz\MarkazManualRequestService;
use App\Services\Markaz\MarkazNotificationService;
use App\Services\Markaz\TransactionSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class SyncMarkazUnit implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public bool $failOnTimeout = true;

    public int $maxExceptions = 3;

    public int $tries = 0;

    public int $uniqueFor = 86400;

    public string $runId;

    public int $deadline;

    public ?int $requestUnitId = null;

    /** Sync process this unit belongs to; set by MarkazNotificationService::trackProcess(). */
    public ?string $processKey = null;

    public function __construct(
        public int $platformId,
        public string $dataset,
        public string $from,
        public string $to,
        public string $cycleAt,
        public string $trigger = 'scheduler',
        public bool $publishSnapshots = false,
        ?int $requestUnitId = null,
    ) {
        if (! in_array($dataset, ['transaction', 'downloader'], true)) {
            throw new InvalidArgumentException('Invalid Markaz dataset.');
        }
        $this->runId = (string) Str::uuid();
        $this->requestUnitId = $requestUnitId;
        $this->deadline = now()->addHours(6)->timestamp;
        $this->onConnection('markaz')->onQueue('markaz-sync');
    }

    public function uniqueId(): string
    {
        if ($this->requestUnitId !== null) {
            return 'manual-request-unit:'.$this->requestUnitId;
        }

        // Cycle and trigger deliberately do not let a queued/running unit be duplicated.
        return implode(':', [$this->platformId, $this->dataset, $this->from, $this->to]);
    }

    public function uniqueVia(): Repository
    {
        return app(MarkazExecutionGuard::class)->cache();
    }

    public function retryUntil(): \DateTimeInterface
    {
        return CarbonImmutable::createFromTimestamp($this->deadline);
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(TransactionSyncService $transactions, DownloaderSyncService $downloaders, MarkazExecutionGuard $guard): void
    {
        $cache = $guard->cache();
        $prefix = 'markaz:job:'.$this->runId;
        try {
            $guard->assertSharedConfiguration();
            if ($this->requestUnitId !== null && ! MarkazSyncRequestUnit::whereKey($this->requestUnitId)->whereIn('status', ['queued', 'running'])->exists()) {
                return;
            }
            $platform = Platform::findOrFail($this->platformId);
            $started = function (SyncLog $log) use ($cache, $prefix) {
                $this->closeInterruptedLog($cache->get($prefix.':log'));
                if ($this->requestUnitId !== null) {
                    app(MarkazManualRequestService::class)->started($this->requestUnitId, $log);
                }
                $cache->put($prefix.':log', $log->id, $this->executionCacheTtl());
            };
            if ($this->dataset === 'transaction') {
                $completed = function (SyncLog $log) {
                    if ($this->publishSnapshots) {
                        app(DashboardSnapshotPublisher::class)->transactions($log, $this->cycleAt);
                    }
                    if ($this->requestUnitId !== null) {
                        app(MarkazManualRequestService::class)->succeeded($this->requestUnitId);
                    }
                };
                $transactions->sync($platform, $this->from, $this->to, $this->trigger, onStarted: $started, onCompleted: $completed);
            } else {
                $completed = function (DownloaderSyncResult $result) {
                    if ($this->publishSnapshots) {
                        app(DashboardSnapshotPublisher::class)->downloaders($result, $this->cycleAt);
                    }
                    if ($this->requestUnitId !== null) {
                        app(MarkazManualRequestService::class)->succeeded($this->requestUnitId);
                    }
                };
                $downloaders->sync($platform, $this->from, $this->to, $this->trigger, onStarted: $started, onCompleted: $completed);
            }
            $cache->forget($prefix.':log');
            $cache->forget($prefix.':failures');
            $this->notifyProcess(fn (MarkazNotificationService $notifications) => $notifications->unitFinished($this->processKey, $this->runId));
        } catch (MarkazApiException $exception) {
            if (! $exception->isRetryable()) {
                $this->fail($exception);

                return;
            }
            $failures = 0;
            if (! in_array($exception->reason, ['unit_busy', 'request_busy', 'local_rate_limit'], true)) {
                $cache->add($prefix.':failures', 0, $this->executionCacheTtl());
                $failures = $cache->increment($prefix.':failures');
                if ($failures >= 3) {
                    $this->fail($exception);

                    return;
                }
            }
            if ($this->requestUnitId !== null) {
                app(MarkazManualRequestService::class)->retrying($this->requestUnitId);
            }
            $this->release(max(1, $exception->retryAfterSeconds ?? ($failures === 2 ? 120 : 30)));
        } catch (QueryException $exception) {
            if ($this->requestUnitId !== null) {
                app(MarkazManualRequestService::class)->retrying($this->requestUnitId);
            }
            // failed_jobs stores the exception string. Keep its infrastructure type and SQLSTATE,
            // but not SQL bindings or a driver's duplicate-value message containing customer data.
            $state = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            $state = preg_match('/\A[A-Z0-9]{5}\z/', $state) ? $state : 'unknown';
            $driver = new \PDOException('Markaz database failure; SQLSTATE '.$state);
            $driver->errorInfo = [$state, $exception->errorInfo[1] ?? null, 'redacted'];
            throw new QueryException($exception->getConnectionName(), '[Markaz query redacted]', [], $driver);
        } catch (InvalidMarkazTransactionException|InvalidArgumentException $exception) {
            $this->fail($exception);
        } catch (Throwable $exception) {
            if ($this->requestUnitId !== null) {
                app(MarkazManualRequestService::class)->retrying($this->requestUnitId);
            }
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $cache = app(MarkazExecutionGuard::class)->cache();
        $prefix = 'markaz:job:'.$this->runId;
        $logId = $cache->get($prefix.':log');
        $this->closeInterruptedLog($logId);
        if ($this->requestUnitId !== null) {
            app(MarkazManualRequestService::class)->failed($this->requestUnitId);
        }
        $cache->forget($prefix.':log');
        $cache->forget($prefix.':failures');
        $this->notifyProcess(fn (MarkazNotificationService $notifications) => $notifications->unitFailed($this, $exception));
    }

    private function notifyProcess(\Closure $callback): void
    {
        try {
            $callback(app(MarkazNotificationService::class));
        } catch (Throwable $notificationException) {
            Log::warning('Markaz failure notification could not be sent.', ['exception' => $notificationException::class]);
        }
    }

    protected function executionCacheTtl(): ?int
    {
        return 86400;
    }

    private function closeInterruptedLog(?int $logId): void
    {
        if ($logId !== null) {
            // Close only this job's unfinished log, never another unit's running attempt.
            $log = SyncLog::find($logId);
            if ($log?->status === 'running') {
                $log->update([
                    'status' => $log->records_fetched > 0 ? 'partial' : 'failed',
                    'finished_at' => now(), 'error_message' => 'reason=job_terminated',
                ]);
            }
        }
    }
}
