<?php

namespace App\Services\Markaz;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Liveness marks for the scheduler and the queue worker, kept in the cache both processes share. */
class MarkazHeartbeat
{
    private const WRITE_EVERY_SECONDS = 15;

    /** A job that holds its reservation this long has been given up on (timeout 900 + queue grace). */
    private const RESERVATION_SECONDS = 960;

    /** @var array<string, int> */
    private array $written = [];

    public function __construct(private readonly MarkazExecutionGuard $guard) {}

    public function beat(string $process): void
    {
        $now = now()->timestamp;
        if (($this->written[$process] ?? 0) > $now - self::WRITE_EVERY_SECONDS) {
            return;
        }
        $this->written[$process] = $now;
        try {
            $this->guard->cache()->put("markaz:heartbeat:{$process}", $now, 86400);
        } catch (Throwable $exception) {
            // A broken cache must never stop the worker or the scheduler that is reporting.
            report($exception);
        }
    }

    /** @return array{scheduler: array{alive: bool, seen_at: ?string}, worker: array{alive: bool, seen_at: ?string}} */
    public function status(): array
    {
        $scheduler = $this->seenAt('scheduler');
        $worker = $this->seenAt('worker');

        return [
            'scheduler' => ['alive' => $this->fresh($scheduler, (int) config('markaz.heartbeat.scheduler_seconds')),
                'seen_at' => $scheduler === null ? null : now()->setTimestamp($scheduler)->toIso8601String()],
            // A worker inside a long job does not loop, so a reserved job also proves it is alive.
            'worker' => ['alive' => $this->fresh($worker, (int) config('markaz.heartbeat.worker_seconds')) || $this->workerHoldsJob(),
                'seen_at' => $worker === null ? null : now()->setTimestamp($worker)->toIso8601String()],
        ];
    }

    private function seenAt(string $process): ?int
    {
        $at = $this->guard->cache()->get("markaz:heartbeat:{$process}");

        return is_numeric($at) ? (int) $at : null;
    }

    private function fresh(?int $at, int $seconds): bool
    {
        return $at !== null && $at > now()->timestamp - $seconds;
    }

    private function workerHoldsJob(): bool
    {
        return DB::connection(config('queue.connections.markaz.connection'))->table('jobs')
            ->whereIn('queue', ['markaz-sync', 'markaz-manual', 'markaz-reconcile', 'markaz-backfill'])
            ->where('reserved_at', '>', now()->timestamp - self::RESERVATION_SECONDS)->exists();
    }
}
