<?php

namespace App\Services\Markaz;

use App\Enums\DashboardDataset;
use App\Models\DashboardSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MarkazCycleCoverage
{
    /** @param list<int> $platformIds @param list<DashboardDataset> $datasets */
    public function latestComplete(array $platformIds, string $from, string $to, array $datasets = [DashboardDataset::Transactions, DashboardDataset::Downloaders]): ?CarbonImmutable
    {
        $platformIds = array_values(array_unique($platformIds));
        $datasets = array_values(array_unique(array_map(fn (DashboardDataset $dataset) => $dataset->value, $datasets)));
        if ($platformIds === [] || $datasets === []) {
            return null;
        }
        $coverage = DashboardSnapshot::query()->whereIn('platform_id', $platformIds)->whereIn('dataset', $datasets)
            ->whereDate('date_from', $from)->whereDate('date_to', $to)->complete()
            ->select('platform_id', 'dataset', 'cutoff_at')->distinct();
        $at = DB::query()->fromSub($coverage->toBase(), 'coverage')->select('cutoff_at')->groupBy('cutoff_at')
            ->havingRaw('COUNT(*) = ?', [count($platformIds) * count($datasets)])
            ->orderByDesc('cutoff_at')->value('cutoff_at');

        return $at === null ? null : CarbonImmutable::parse($at, 'Asia/Jakarta');
    }
}
