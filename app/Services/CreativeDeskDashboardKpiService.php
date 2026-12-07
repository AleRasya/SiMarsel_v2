<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardKpiService
{
    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Aggregate calendar plan KPI and per-staff individual KPI separately without joining target sources.
     *
     * @return array<string, mixed>
     */
    public function summarize(CreativeDeskDashboardFilter $filter): array
    {
        return [
            'filter' => $filter->toArray(),
            'calendar' => $this->calendarMetrics($filter),
            'individual' => $this->individualMetrics($filter),
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function calendarMetrics(CreativeDeskDashboardFilter $filter): array
    {
        $planAggregate = $this->repository
            ->calendarPlansQuery($filter)
            ->selectRaw('COUNT(calendar_plans.amount) as non_null_count, SUM(calendar_plans.amount) as total_amount')
            ->first();

        $target = $planAggregate !== null && (int) $planAggregate->non_null_count > 0
            ? (int) $planAggregate->total_amount
            : null;

        $readyScriptIds = $this->repository->readyScriptOptionIds();
        // Missing Ready master option means realization cannot be computed (null), distinct from 0 matching contents.
        $realization = $readyScriptIds === []
            ? null
            : (int) $this->repository
                ->contentsForKpiQuery($filter, dateColumn: 'created_date')
                ->whereIn('contents.script_status', $readyScriptIds)
                ->selectRaw('COUNT(DISTINCT contents.id) as total')
                ->value('total');

        return $this->calculateMetrics($target, $realization);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function individualMetrics(CreativeDeskDashboardFilter $filter): array
    {
        $kpiRows = $this->repository
            ->kpisQuery($filter, dateColumn: 'work_date')
            ->select(['kpis.user_id', 'kpis.kpi_type'])
            ->selectRaw('COUNT(kpis.amount) as non_null_count, SUM(kpis.amount) as total_amount')
            ->groupBy('kpis.user_id', 'kpis.kpi_type')
            ->get();

        // Key targets by (account_id, kpi_type) so historical realization follows the stored target type even after division transfer.
        $targetsByAccount = [];
        foreach ($kpiRows as $row) {
            $accountId = (int) $row->user_id;
            $kpiType = (string) $row->kpi_type;
            $hasTarget = (int) $row->non_null_count > 0;
            $targetsByAccount[$accountId][$kpiType] = [
                'has_target' => $hasTarget,
                'target' => $hasTarget ? (int) $row->total_amount : null,
            ];
        }

        $marketingRealizations = $this->repository
            ->contentsForKpiQuery($filter, dateColumn: 'script_ready_at', staffColumn: 'marketing_user_id')
            ->select('contents.marketing_user_id as account_id')
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.marketing_user_id')
            ->pluck('total', 'account_id')
            ->map(fn ($count) => (int) $count)
            ->all();

        $creativeRealizations = $this->repository
            ->contentsForKpiQuery($filter, dateColumn: 'production_done_at', staffColumn: 'editor_account_id')
            ->select('contents.editor_account_id as account_id')
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.editor_account_id')
            ->pluck('total', 'account_id')
            ->map(fn ($count) => (int) $count)
            ->all();

        $candidateIds = array_values(array_unique(array_map('intval', array_merge(
            array_keys($targetsByAccount),
            array_keys($marketingRealizations),
            array_keys($creativeRealizations),
        ))));

        if ($candidateIds === []) {
            return [];
        }

        $items = [];
        foreach ($this->repository->accountsByIds($candidateIds) as $account) {
            $accountId = (int) $account->id;
            $accountTargets = $targetsByAccount[$accountId] ?? [];

            $kpiTypes = $this->orderedKpiTypesForAccount(
                array_keys($accountTargets),
                ($marketingRealizations[$accountId] ?? 0) > 0,
                ($creativeRealizations[$accountId] ?? 0) > 0,
            );

            $division = $account->division_id !== null ? [
                'id' => (int) $account->division_id,
                'code_division' => (string) $account->division_code,
                'name' => (string) $account->division_name,
            ] : null;

            foreach ($kpiTypes as $kpiType) {
                $targetRow = $accountTargets[$kpiType] ?? null;
                $hasTarget = $targetRow !== null && $targetRow['has_target'];
                $target = $hasTarget ? $targetRow['target'] : null;

                $realization = match ($kpiType) {
                    CreativeDeskDashboardFilter::KPI_TYPE_MARKETING => $marketingRealizations[$accountId] ?? 0,
                    CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE => $creativeRealizations[$accountId] ?? 0,
                    default => null,
                };

                if (! $hasTarget && ($realization === null || $realization === 0)) {
                    continue;
                }

                $items[] = [
                    'account_id' => $accountId,
                    'fullname' => (string) $account->fullname,
                    'username' => (string) $account->username,
                    'is_active' => (bool) $account->is_active,
                    'division' => $division,
                    'kpi_type' => $kpiType !== '' ? $kpiType : null,
                    ...$this->calculateMetrics($target, $realization),
                ];
            }
        }

        return $items;
    }

    /**
     * Order known KPI types deterministically (marketing, then creative), followed by any unexpected stored types.
     *
     * @param  list<string>  $targetTypes
     * @return list<string>
     */
    private function orderedKpiTypesForAccount(
        array $targetTypes,
        bool $hasMarketingRealization,
        bool $hasCreativeRealization,
    ): array {
        $present = array_fill_keys($targetTypes, true);

        if ($hasMarketingRealization) {
            $present[CreativeDeskDashboardFilter::KPI_TYPE_MARKETING] = true;
        }

        if ($hasCreativeRealization) {
            $present[CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE] = true;
        }

        $ordered = [];
        foreach (CreativeDeskDashboardFilter::KPI_TYPES as $knownType) {
            if (isset($present[$knownType])) {
                $ordered[] = $knownType;
                unset($present[$knownType]);
            }
        }

        $extraTypes = array_keys($present);
        sort($extraTypes, SORT_STRING);

        return array_merge($ordered, $extraTypes);
    }

    /**
     * @return array{
     *     target: ?int,
     *     target_status: string,
     *     realization: ?int,
     *     achievement: ?float,
     *     difference: ?int,
     *     remaining: ?int,
     * }
     */
    private function calculateMetrics(?int $target, ?int $realization): array
    {
        $targetStatus = match (true) {
            $target === null => 'unavailable',
            $target === 0 => 'zero',
            default => 'available',
        };

        if ($target === null || $realization === null) {
            return [
                'target' => $target,
                'target_status' => $targetStatus,
                'realization' => $realization,
                'achievement' => null,
                'difference' => null,
                'remaining' => null,
            ];
        }

        return [
            'target' => $target,
            'target_status' => $targetStatus,
            'realization' => $realization,
            'achievement' => $target > 0 ? round(($realization / $target) * 100, 2) : null,
            'difference' => $realization - $target,
            'remaining' => max($target - $realization, 0),
        ];
    }
}
