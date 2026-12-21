<?php

namespace App\Services\Markaz;

use App\Enums\DashboardDataset;
use App\Enums\MarkazTransactionStatus;
use App\Enums\TransactionDateBasis;
use App\Models\DashboardSnapshot;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Services\PaymentMethodSnapshotRecorder;
use App\Services\TransactionAggregationService;
use App\Support\TransactionAggregation\AggregationFilter;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

class DashboardSnapshotPublisher
{
    public function __construct(
        private readonly TransactionAggregationService $aggregations,
        private readonly PaymentMethodSnapshotRecorder $paymentMethods,
    ) {}

    /** @return list<DashboardSnapshot> */
    public function transactions(SyncLog $log, string $cycleAt): array
    {
        $log = $this->successfulLog($log, 'transaction');
        $cycle = $this->cycle($cycleAt, $log);

        return DB::transaction(function () use ($log, $cycle) {
            Platform::whereKey($log->platform_id)->lockForUpdate()->firstOrFail();
            $snapshots = [];
            // A payment day needs the prior created day too (Markaz's 24-hour payment window).
            // The first created day alone cannot establish both date bases on initial import.
            for ($day = CarbonImmutable::instance($log->date_from)->addDay(); $day <= $log->date_to; $day = $day->addDay()) {
                $wasComplete = DashboardSnapshot::where('platform_id', $log->platform_id)
                    ->forPeriod(DashboardDataset::Transactions, $day, $day)
                    ->where('cutoff_at', $cycle->toDateTimeString())
                    ->where('is_complete', true)
                    ->exists();
                $snapshot = $this->persist($log->platform_id, DashboardDataset::Transactions, $day, $cycle,
                    fn () => $this->transactionPayload($log->platform_id, $day));
                if ($snapshot !== null) {
                    $snapshots[] = $snapshot;
                    // Never reconstruct a method snapshot for an older completed cycle from today's changed statuses.
                    if (! $wasComplete) {
                        $this->paymentMethods->recordCompleteDay($log->platform_id, $day, $cycle);
                    }
                }
            }

            return $snapshots;
        });
    }

    /** @return list<DashboardSnapshot> */
    public function downloaders(DownloaderSyncResult $result, string $cycleAt): array
    {
        $log = $this->successfulLog($result->log, 'downloader');
        $cycle = $this->cycle($cycleAt, $log);
        $expected = (int) CarbonImmutable::instance($log->date_from)->diffInDays($log->date_to) + 1;
        if (count($result->days) !== $expected) {
            throw new LogicException('Snapshot downloader input is incomplete.');
        }

        return DB::transaction(function () use ($result, $log, $cycle) {
            Platform::whereKey($log->platform_id)->lockForUpdate()->firstOrFail();
            $snapshots = [];
            $seen = [];
            foreach ($result->days as $source) {
                $day = CarbonImmutable::parse($source['date'], 'Asia/Jakarta');
                if (isset($seen[$source['date']]) || $day < $log->date_from || $day > $log->date_to
                    || ! is_int($source['total']) || $source['total'] < 0 || ! is_bool($source['is_final'])) {
                    throw new LogicException('Snapshot downloader input is invalid.');
                }
                $seen[$source['date']] = true;
                $snapshot = $this->persist($log->platform_id, DashboardDataset::Downloaders, $day, $cycle, fn () => [
                    'total' => $source['total'], 'daily' => [$source['date'] => $source['total']],
                    'source_finality' => [$log->platform_id => [$source['date'] => $source['is_final']]],
                ]);
                if ($snapshot !== null) {
                    $snapshots[] = $snapshot;
                }
            }

            return $snapshots;
        });
    }

    private function successfulLog(SyncLog $log, string $type): SyncLog
    {
        $log = $log->fresh();
        if ($log === null || $log->status !== 'success' || $log->sync_type !== $type
            || $log->started_at === null || $log->finished_at === null || $log->date_from === null || $log->date_to === null) {
            throw new LogicException('Only a successful sync unit may publish a complete snapshot.');
        }

        return $log;
    }

    private function cycle(string $cycleAt, SyncLog $log): CarbonImmutable
    {
        $cycle = CarbonImmutable::parse($cycleAt, 'Asia/Jakarta')->setTimezone('Asia/Jakarta');
        if (! $cycle->equalTo($cycle->startOfHour()) || $cycle->isFuture() || $cycle->gt($log->started_at)) {
            throw new LogicException('Invalid snapshot cycle label.');
        }

        return $cycle;
    }

    private function persist(int $platformId, DashboardDataset $dataset, CarbonImmutable $day, CarbonImmutable $cycle, Closure $payload): ?DashboardSnapshot
    {
        if ($day->startOfDay()->gt($cycle->startOfDay())) {
            throw new LogicException('A cycle cannot publish future days.');
        }
        $scope = DashboardSnapshot::where('platform_id', $platformId)->forPeriod($dataset, $day, $day);
        $existing = (clone $scope)->where('cutoff_at', $cycle->toDateTimeString())->lockForUpdate()->first();
        if ($existing?->is_complete) {
            return $existing;
        }
        // A late retry must not reconstruct an older cycle from a newer observed state.
        if ((clone $scope)->complete()->where('cutoff_at', '>', $cycle->toDateTimeString())->exists()) {
            return null;
        }
        $snapshot = $existing ?? new DashboardSnapshot([
            'platform_id' => $platformId, 'dataset' => $dataset, 'date_from' => $day->toDateString(),
            'date_to' => $day->toDateString(), 'cutoff_at' => $cycle,
        ]);
        $snapshot->fill(['payload' => $payload(), 'is_complete' => true, 'recorded_at' => now()])->save();

        return $snapshot;
    }

    private function transactionPayload(int $platformId, CarbonImmutable $day): array
    {
        $fields = ['platform_id', 'markaz_transaction_id', 'markaz_ref_id', 'markaz_customer_id', 'markaz_created_at',
            'paid_date', 'paid_time', 'source_status', 'effective_status', 'is_claim_coupon', 'nominal', 'net_nominal'];
        $rows = [];
        $query = Transaction::where('platform_id', $platformId)->where(fn ($query) => $query
            ->whereBetween('markaz_created_at', [$day->startOfDay()->toDateTimeString(), $day->endOfDay()->toDateTimeString()])
            ->orWhereDate('paid_date', $day->toDateString()));
        foreach ($query->select($fields)->cursor() as $transaction) {
            if ($transaction->markaz_transaction_id === null || $transaction->markaz_created_at === null) {
                throw new LogicException('Snapshot source identity or dates are unavailable.');
            }
            $row = [];
            foreach ($fields as $field) {
                $row[$field] = $transaction->getAttribute($field);
            }
            $rows[] = $row;
        }
        // The cycle labels collection time, not an exact event-time boundary. Include the observed
        // response for this day even if some events occurred after the scheduled hour.
        $created = $this->aggregations->aggregate($rows, new AggregationFilter(
            [$platformId], $day, $day, TransactionDateBasis::Created, $day->addDay(),
        ))['metrics'];
        $paid = $this->aggregations->aggregate($rows, new AggregationFilter(
            [$platformId], $day, $day, TransactionDateBasis::Paid, $day->addDay(),
        ))['metrics'];
        $claims = array_fill_keys(array_map(fn ($status) => strtolower($status->name), MarkazTransactionStatus::cases()), ['count' => 0, 'nominal' => 0.0, 'net_nominal' => 0.0]);
        $unknownClaims = 0;
        $unknownClaimNominal = 0.0;
        $unknownClaimNetNominal = 0.0;
        foreach ($this->aggregations->buyerRows($rows) as $record) {
            if (! $record->isClaimCoupon || $record->createdDate() !== $day->toDateString()) {
                continue;
            }
            if ($record->reportStatus === null) {
                $unknownClaims++;
                $unknownClaimNominal += $record->nominal;
                $unknownClaimNetNominal += $record->netNominal;
            } else {
                $key = strtolower($record->reportStatus->name);
                $claims[$key]['count']++;
                $claims[$key]['nominal'] += $record->nominal;
                $claims[$key]['net_nominal'] += $record->netNominal;
            }
        }
        $status = $created['status_breakdown'];
        foreach ($claims as $key => $values) {
            $status[$key]['count'] += $values['count'];
            $status[$key]['nominal'] += $values['nominal'];
            $status[$key]['net_nominal'] += $values['net_nominal'];
        }

        return [...$created, ...$paid, 'purchase_status_breakdown' => $created['status_breakdown'],
            'claim_status_breakdown' => $claims, 'status_breakdown' => $status,
            'unknown_claim_count' => $unknownClaims, 'unknown_total_status_count' => $created['unknown_status_count'] + $unknownClaims,
            'unknown_total_status_nominal' => $created['unknown_status_nominal'] + $unknownClaimNominal,
            'unknown_total_status_net_nominal' => $created['unknown_status_net_nominal'] + $unknownClaimNetNominal];
    }
}
