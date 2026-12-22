<?php

namespace App\Repositories;

use App\Models\Platform;
use App\Models\Transaction;
use App\Support\Period\PeriodCoverageSource;
use App\Support\Period\PeriodSelection;
use App\Support\TransactionAggregation\TransactionRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads dashboard_snapshots.cutoff_at from the complete records of the requested scope.
 * Until the table is migrated (FIX-15) every platform has unknown coverage.
 */
class DashboardSnapshotCoverageRepository implements PeriodCoverageSource
{
    private const TABLE = 'dashboard_snapshots';

    public function completeCutoffs(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $slugs = Platform::query()
            ->when($platforms !== [], fn ($query) => $query->whereIn('slug', $platforms))
            ->pluck('slug', 'id');

        $cutoffs = $slugs->mapWithKeys(fn (string $slug) => [$slug => []])->all();

        if ($slugs->isEmpty() || ! Schema::hasTable(self::TABLE)) {
            return $cutoffs;
        }

        $records = DB::table(self::TABLE)
            ->whereIn('platform_id', $slugs->keys())
            ->where('dataset', $dataset)
            ->whereDate('date_from', $dateFrom->toDateString())
            ->whereDate('date_to', $dateTo->toDateString())
            ->where('is_complete', true)
            ->get(['platform_id', 'cutoff_at']);

        foreach ($records as $record) {
            $cutoffs[$slugs[$record->platform_id]][] = CarbonImmutable::parse($record->cutoff_at, TransactionRecord::TIMEZONE)
                ->setTimezone(TransactionRecord::TIMEZONE);
        }

        return $cutoffs;
    }

    public function dailyCoverage(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $slugs = Platform::query()
            ->when($platforms !== [], fn ($query) => $query->whereIn('slug', $platforms))
            ->pluck('slug', 'id');

        $coverage = $slugs->mapWithKeys(fn (string $slug) => [$slug => []])->all();

        if ($slugs->isEmpty() || ! Schema::hasTable(self::TABLE)) {
            return $coverage;
        }

        $records = DB::table(self::TABLE)
            ->whereIn('platform_id', $slugs->keys())
            ->where('dataset', $dataset)
            ->where('is_complete', true)
            ->whereDate('date_from', '<=', $dateTo->toDateString())
            ->whereDate('date_to', '>=', $dateFrom->toDateString())
            ->get(['platform_id', 'date_from', 'date_to', 'cutoff_at']);

        foreach ($records as $record) {
            $slug = $slugs[$record->platform_id];
            $cutoff = CarbonImmutable::parse($record->cutoff_at, TransactionRecord::TIMEZONE)
                ->setTimezone(TransactionRecord::TIMEZONE);
            $from = CarbonImmutable::parse($record->date_from, TransactionRecord::TIMEZONE)->startOfDay()->max($dateFrom->startOfDay());
            $to = CarbonImmutable::parse($record->date_to, TransactionRecord::TIMEZONE)->startOfDay()->min($dateTo->startOfDay());

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                if ($cutoff->gt($day)) {
                    $coverage[$slug][$day->toDateString()][] = $cutoff;
                }
            }
        }

        return $coverage;
    }

    /**
     * Stored records of the dataset in the range, regardless of snapshot coverage.
     * The downloader dataset has no own rows, so only the live transaction table counts.
     */
    public function hasData(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): bool
    {
        if ($dataset !== PeriodSelection::DATASET_TRANSACTIONS) {
            return false;
        }

        $source = Transaction::query()
            ->when($platforms !== [], fn ($query) => $query->whereIn(
                'platform_id',
                Platform::query()->whereIn('slug', $platforms)->pluck('id'),
            ))
            ->whereBetween('markaz_created_at', [$dateFrom->startOfDay(), $dateTo->endOfDay()])
            ->whereNotNull('markaz_transaction_id');

        return (clone $source)->exists();
    }
}
