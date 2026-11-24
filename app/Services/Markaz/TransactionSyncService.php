<?php

namespace App\Services\Markaz;

use App\Exceptions\InvalidMarkazTransactionException;
use App\Exceptions\MarkazApiException;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Services\PromoCodeUsageService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

class TransactionSyncService
{
    public function __construct(
        private readonly MarkazApiClient $client,
        private readonly MarkazTransactionMapper $mapper,
        private readonly PromoCodeUsageService $promo,
    ) {}

    /** One platform/date unit. A job rerun always starts at page 1; request retries stay on the same page. */
    public function sync(Platform $platform, string $from, string $to, string $trigger = 'manual', int $perPage = 1000, ?Closure $onStarted = null, ?Closure $onCompleted = null): SyncLog
    {
        return app(MarkazExecutionGuard::class)->unit((int) $platform->id, 'transaction',
            fn () => $this->syncUnlocked($platform, $from, $to, $trigger, $perPage, $onStarted, $onCompleted));
    }

    private function syncUnlocked(Platform $platform, string $from, string $to, string $trigger, int $perPage, ?Closure $onStarted, ?Closure $onCompleted): SyncLog
    {
        if (! $platform->exists || ! in_array($trigger, ['manual', 'scheduler', 'reconciliation', 'backfill'], true)) {
            throw new InvalidArgumentException('Invalid transaction sync unit.');
        }

        if (Validator::make(['from' => $from, 'to' => $to, 'per_page' => $perPage], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['integer', 'between:1,1000'],
        ])->fails()) {
            throw new InvalidArgumentException('Invalid transaction sync date range or page size.');
        }

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1 > 31) {
            throw new InvalidArgumentException('Transaction sync unit exceeds 31 days.');
        }

        $log = SyncLog::create([
            'platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => $trigger,
            'date_from' => $from, 'date_to' => $to, 'status' => 'running',
            'records_fetched' => 0, 'records_created' => 0, 'records_updated' => 0, 'started_at' => now(),
        ]);
        $fetched = $created = $updated = $committedPages = 0;
        $seen = [];
        $meta = null;
        $page = 1;

        try {
            $onStarted?->__invoke($log);
            for ($page = 1; ; $page++) {
                $body = $this->client->transactionPage($platform->slug, $from, $to, $page, $perPage);
                $fetched += count($body['data']);
                $currentMeta = [$body['meta']['total'], $body['meta']['last_page']];
                if ($meta !== null && $currentMeta !== $meta) {
                    throw new InvalidMarkazTransactionException('pagination_changed');
                }
                $meta = $currentMeta;
                $mapped = [];
                foreach ($body['data'] as $row) {
                    $record = $this->mapper->map($row, $from, $to);
                    $id = $record['attributes']['markaz_transaction_id'];
                    if (isset($seen[$id])) {
                        throw new InvalidMarkazTransactionException('duplicate_source_id');
                    }
                    $seen[$id] = true;
                    $mapped[] = $record;
                }

                [$pageCreated, $pageUpdated] = DB::transaction(function () use ($mapped, $platform) {
                    $pageCreated = $pageUpdated = 0;
                    $syncedAt = now();
                    foreach ($mapped as $record) {
                        $attributes = $record['attributes'];
                        $transaction = Transaction::query()->where('platform_id', $platform->id)
                            ->where('markaz_transaction_id', $attributes['markaz_transaction_id'])->lockForUpdate()->first();
                        $transaction ??= new Transaction(['platform_id' => $platform->id]);
                        $isNew = ! $transaction->exists;
                        $transaction->fill($attributes);
                        if ($transaction->isSuccessful() && $record['paid_at'] !== null) {
                            $transaction->paid_date = $record['paid_at']->toDateString();
                            $transaction->paid_time = $record['paid_at']->format('H:i:s');
                        }
                        $changed = $transaction->isDirty();
                        $transaction->synced_at = $syncedAt;
                        // Explicit normalization sees parsed codes and is atomic with the source row.
                        $transaction->saveQuietly();
                        $this->promo->normalizeFromMarkaz($transaction, $record['codes']);
                        $pageCreated += (int) $isNew;
                        $pageUpdated += (int) (! $isNew && $changed);
                    }

                    return [$pageCreated, $pageUpdated];
                });

                $committedPages++;
                $created += $pageCreated;
                $updated += $pageUpdated;
                $log->update(['records_fetched' => $fetched, 'records_created' => $created, 'records_updated' => $updated]);

                if ($page === $meta[1]) {
                    break;
                }
            }
            DB::transaction(function () use ($log, $onCompleted) {
                $log->update(['status' => 'success', 'finished_at' => now()]);
                $onCompleted?->__invoke($log->refresh());
                $log->update(['finished_at' => now()]);
            });
        } catch (Throwable $exception) {
            // Persist failure state without converting infrastructure errors into a successful sync.
            $reason = match (true) {
                $exception instanceof MarkazApiException => $exception->reason,
                $exception instanceof InvalidMarkazTransactionException => $exception->reason,
                $exception instanceof InvalidArgumentException => 'invalid_unit_parameters',
                default => 'storage_or_processing_failed',
            };
            $log->update([
                'status' => $committedPages > 0 ? 'partial' : 'failed', 'finished_at' => now(),
                'error_message' => 'page='.$page.'; reason='.$reason,
                'records_fetched' => $fetched, 'records_created' => $created, 'records_updated' => $updated,
            ]);
            throw $exception;
        }

        return $log->refresh();
    }
}
