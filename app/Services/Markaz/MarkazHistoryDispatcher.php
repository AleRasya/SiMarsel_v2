<?php

namespace App\Services\Markaz;

use App\Jobs\Markaz\SyncMarkazHistoryUnit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class MarkazHistoryDispatcher
{
    public function reconcile(): void
    {
        if (! config('markaz.enabled')) {
            return;
        }
        $end = CarbonImmutable::now('Asia/Jakarta')->subDay();
        $this->dispatch('reconciliation', $end->subDays(29)->toDateString(), $end->toDateString());
    }

    /** Registers bounded jobs incrementally; no HTTP calls and no full-history array in memory. */
    public function dispatch(string $trigger, string $from, string $to, array $slugs = [], string $dataset = 'both', bool $dryRun = false): array
    {
        if (! in_array($trigger, ['reconciliation', 'backfill'], true) || ! in_array($dataset, ['both', 'transaction', 'downloader'], true)
            || Validator::make(['from' => $from, 'to' => $to], [
                'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2024-01-01', 'before_or_equal:today'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            ])->fails()) {
            throw new InvalidArgumentException('Rentang tanggal atau jenis data tidak valid. Histori dimulai 1 Januari 2024 dan tidak boleh melewati hari ini.');
        }
        $platforms = app(MarkazSyncDispatcher::class)->platforms();
        $slugs = array_values(array_unique($slugs));
        if ($slugs !== [] && array_diff($slugs, $platforms->pluck('slug')->all()) !== []) {
            throw new InvalidArgumentException('Platform tidak ditemukan atau belum masuk rollout Markaz.');
        }
        $platforms = $platforms->when($slugs !== [], fn ($rows) => $rows->whereIn('slug', $slugs));
        if (! $dryRun) {
            app(MarkazExecutionGuard::class)->assertSharedConfiguration();
        }
        $end = CarbonImmutable::parse($to, 'Asia/Jakarta');
        $cycle = CarbonImmutable::now('Asia/Jakarta')->startOfHour()->toIso8601String();
        $queued = $skipped = 0;
        $run = function (Closure $queue) use ($platforms, $dataset, $from, $end, $dryRun, $cycle, $trigger, &$queued, &$skipped) {
            foreach ($platforms as $platform) {
                foreach ($dataset === 'both' ? ['transaction', 'downloader'] : [$dataset] as $type) {
                    for ($start = CarbonImmutable::parse($from, 'Asia/Jakarta'); $start <= $end; $start = $unitEnd->addDay()) {
                        // Thirty-one-day downloader units are deliberately smaller than the API maximum.
                        $unitEnd = $type === 'transaction' ? $start : $start->addDays(30)->min($end);
                        if ($dryRun) {
                            $queued++;

                            continue;
                        }
                        $job = new SyncMarkazHistoryUnit($platform->id, $type, $start->toDateString(), $unitEnd->toDateString(), $cycle, $trigger);
                        $unique = app(UniqueLock::class);
                        if (! $unique->acquire($job)) {
                            $skipped++;

                            continue;
                        }
                        try {
                            $queue($job);
                        } catch (Throwable $exception) {
                            $unique->release($job);
                            throw $exception;
                        }
                        $queued++;
                    }
                }
            }
        };
        // Each real dispatch is one sync process: its failed units are reported once, after the last unit finishes.
        $dryRun ? $run(fn () => null) : app(MarkazNotificationService::class)->trackProcess('history:'.$trigger.':'.Str::uuid(), $run);

        return ['queued' => $queued, 'already_queued' => $skipped, 'platforms' => $platforms->pluck('slug')->values()->all(), 'from' => $from, 'to' => $to];
    }
}
