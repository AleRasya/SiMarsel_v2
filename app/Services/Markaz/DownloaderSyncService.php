<?php

namespace App\Services\Markaz;

use App\Exceptions\MarkazApiException;
use App\Models\Downloader;
use App\Models\Platform;
use App\Models\SyncLog;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

class DownloaderSyncService
{
    public function __construct(private readonly MarkazApiClient $client) {}

    /** One bounded dataset response with atomic persistence, protected by shared execution locks. */
    public function sync(Platform $platform, string $from, ?string $to = null, string $trigger = 'manual', ?Closure $onStarted = null, ?Closure $onCompleted = null): DownloaderSyncResult
    {
        return app(MarkazExecutionGuard::class)->unit((int) $platform->id, 'downloader',
            fn () => $this->syncUnlocked($platform, $from, $to, $trigger, $onStarted, $onCompleted));
    }

    private function syncUnlocked(Platform $platform, string $from, ?string $to, string $trigger, ?Closure $onStarted, ?Closure $onCompleted): DownloaderSyncResult
    {
        $to ??= $from;
        if (! $platform->exists || ! in_array($trigger, ['manual', 'scheduler', 'reconciliation', 'backfill'], true)
            || Validator::make(['from' => $from, 'to' => $to], [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ])->fails()) {
            throw new InvalidArgumentException('Invalid downloader sync unit.');
        }

        $start = CarbonImmutable::parse($from, 'Asia/Jakarta');
        $end = CarbonImmutable::parse($to, 'Asia/Jakarta');
        if ($start->diffInDays($end) + 1 > 366) {
            throw new InvalidArgumentException('Downloader sync unit exceeds 366 days.');
        }

        $log = SyncLog::create([
            'platform_id' => $platform->id, 'sync_type' => 'downloader', 'trigger_type' => $trigger,
            'date_from' => $from, 'date_to' => $to, 'status' => 'running',
            'records_fetched' => 0, 'records_created' => 0, 'records_updated' => 0, 'started_at' => now(),
        ]);
        $fetched = $created = $updated = 0;
        $committed = false;

        try {
            $onStarted?->__invoke($log);
            if ($from === $to) {
                $body = $this->client->downloader($platform->slug, $from);
                $rows = [$body['data']];
            } else {
                $body = $this->client->downloaderRange($platform->slug, $from, $to);
                $rows = $body['data'];
            }

            $fetched = count($rows);
            $days = $this->validatedDays($rows, $start, $end);
            [$created, $updated] = DB::transaction(function () use ($days, $platform) {
                $created = $updated = 0;
                foreach ($days as $day) {
                    $downloader = Downloader::query()->where('platform_id', $platform->id)
                        ->whereDate('date', $day['date'])->lockForUpdate()->first();
                    $downloader ??= new Downloader(['platform_id' => $platform->id, 'date' => $day['date']]);
                    $isNew = ! $downloader->exists;
                    $downloader->total = $day['total'];
                    $changed = $downloader->isDirty('total');
                    $downloader->save();
                    $created += (int) $isNew;
                    $updated += (int) (! $isNew && $changed);
                }

                return [$created, $updated];
            });
            $committed = true;
            DB::transaction(function () use ($log, $fetched, $created, $updated, $days, $onCompleted) {
                $log->update([
                    'status' => 'success', 'records_fetched' => $fetched, 'records_created' => $created,
                    'records_updated' => $updated, 'finished_at' => now(),
                ]);
                $onCompleted?->__invoke(new DownloaderSyncResult($log->refresh(), $days));
                $log->update(['finished_at' => now()]);
            });
        } catch (Throwable $exception) {
            $reason = match (true) {
                $exception instanceof MarkazApiException => $exception->reason,
                $exception instanceof InvalidArgumentException => 'invalid_unit_parameters',
                default => 'storage_or_processing_failed',
            };
            $log->update([
                'status' => $committed ? 'partial' : 'failed', 'finished_at' => now(),
                'records_fetched' => $fetched, 'records_created' => $created, 'records_updated' => $updated,
                'error_message' => 'reason='.$reason,
            ]);
            throw $exception;
        }

        return new DownloaderSyncResult($log->refresh(), $days);
    }

    /** @return list<array{date: string, total: int, is_final: bool}> */
    private function validatedDays(array $rows, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $expected = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $expected[$date->toDateString()] = true;
        }

        if (! array_is_list($rows) || count($rows) !== count($expected)) {
            throw new MarkazApiException('incomplete_downloader_range');
        }

        $days = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['date'] ?? null)
                || ! isset($expected[$row['date']]) || isset($days[$row['date']])
                || ! is_int($row['total'] ?? null) || $row['total'] < 0
                || ! is_bool($row['is_final'] ?? null)) {
                throw new MarkazApiException('invalid_downloader_range');
            }
            $days[$row['date']] = ['date' => $row['date'], 'total' => $row['total'], 'is_final' => $row['is_final']];
        }

        ksort($days);

        return array_values($days);
    }
}
