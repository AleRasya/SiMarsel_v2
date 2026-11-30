<?php

namespace App\Jobs\Markaz;

use App\Services\Markaz\DownloaderSyncService;
use App\Services\Markaz\MarkazExecutionGuard;
use App\Services\Markaz\MarkazHistoryWindow;
use App\Services\Markaz\TransactionSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SyncMarkazHistoryUnit extends SyncMarkazUnit
{
    // Historical jobs can wait several nights; their reservation must outlive that wait.
    public int $uniqueFor = 31536000;

    public function __construct(int $platformId, string $dataset, string $from, string $to, string $cycleAt, string $trigger)
    {
        if (! in_array($trigger, ['reconciliation', 'backfill'], true)) {
            throw new InvalidArgumentException('Invalid Markaz history trigger.');
        }
        parent::__construct($platformId, $dataset, $from, $to, $cycleAt, $trigger);
        // A finite one-year execution horizon replaces the routine job's six-hour deadline.
        $this->deadline = now()->addSeconds($this->uniqueFor)->timestamp;
        $this->onQueue($trigger === 'reconciliation' ? 'markaz-reconcile' : 'markaz-backfill');
        if (! MarkazHistoryWindow::isOpen()) {
            $this->delay(MarkazHistoryWindow::nextOpening());
        }
    }

    public function uniqueId(): string
    {
        // Waiting history must not reserve a higher-priority operational/reconciliation unit.
        // The shared platform/dataset service lock still excludes overlapping execution.
        return $this->trigger.':'.parent::uniqueId();
    }

    public function retryUntil(): \DateTimeInterface
    {
        return CarbonImmutable::createFromTimestamp($this->deadline);
    }

    protected function executionCacheTtl(): ?int
    {
        // Preserve the bounded API-failure count and interrupted-log reference across nights.
        return null;
    }

    public function handle(TransactionSyncService $transactions, DownloaderSyncService $downloaders, MarkazExecutionGuard $guard): void
    {
        if (! config('markaz.enabled') || ! MarkazHistoryWindow::isOpen()) {
            $this->release(max(1, MarkazHistoryWindow::nextOpening()->timestamp - now()->timestamp));

            return;
        }
        $higherQueues = ['markaz-sync', 'markaz-manual'];
        if ($this->trigger === 'backfill') {
            $higherQueues[] = 'markaz-reconcile';
        }
        if (DB::connection(config('queue.connections.markaz.connection'))->table('jobs')
            ->whereIn('queue', $higherQueues)->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp)->exists()) {
            $this->release(30);

            return;
        }
        // At 04:00 a running unit may finish within the existing 900-second timeout.
        // A released/retried unit must pass the window check again before any request.
        parent::handle($transactions, $downloaders, $guard);
    }
}
