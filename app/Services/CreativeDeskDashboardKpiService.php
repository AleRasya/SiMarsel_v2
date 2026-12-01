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
        $realization = $readyScriptIds === []
            ? 0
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
        $kpiTargets = $this->repository
            ->kpisQuery($filter, dateColumn: 'work_date')
            ->select('kpis.user_id')
            ->selectRaw('COUNT(kpis.amount) as non_null_count, SUM(kpis.amount) as total_amount')
            ->groupBy('kpis.user_id')
            ->get()
            ->keyBy('user_id');

        $marketingRealizations = $this->repository
            ->contentsForKpiQuery($filter, dateColumn: 'script_ready_at', staffColumn: 'marketing_user_id')
            ->select('contents.marketing_user_id as account_id')
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.marketing_user_id')
            ->pluck('total', 'account_id')
            ->map(fn ($count) => (int) $count)
            ->all();

        $creativeRealizations = $this->repository
            ->contentsForKpiQuery($filter, dateColumn: 'creative_done_at', staffColumn: 'editor_account_id')
            ->select('contents.editor_account_id as account_id')
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.editor_account_id')
            ->pluck('total', 'account_id')
            ->map(fn ($count) => (int) $count)
            ->all();

        $candidateIds = array_values(array_unique(array_map('intval', array_merge(
            $kpiTargets->keys()->all(),
            array_keys($marketingRealizations),
            array_keys($creativeRealizations),
        ))));

        if ($candidateIds === []) {
            return [];
        }

        $items = [];
        foreach ($this->repository->accountsByIds($candidateIds) as $account) {
            $accountId = (int) $account->id;
            $role = CreativeDeskDashboardFilter::divisionRole(
                $account->division_code !== null ? (string) $account->division_code : null,
                $account->division_name !== null ? (string) $account->division_name : null,
            );

            $kpiRow = $kpiTargets->get($accountId);
            $hasTarget = $kpiRow !== null && (int) $kpiRow->non_null_count > 0;
            $target = $hasTarget ? (int) $kpiRow->total_amount : null;

            $realization = match ($role) {
                CreativeDeskDashboardFilter::ROLE_MARKETING => $marketingRealizations[$accountId] ?? 0,
                CreativeDeskDashboardFilter::ROLE_CREATIVE => $creativeRealizations[$accountId] ?? 0,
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
                'division' => $account->division_id !== null ? [
                    'id' => (int) $account->division_id,
                    'code_division' => (string) $account->division_code,
                    'name' => (string) $account->division_name,
                ] : null,
                'role' => $role,
                ...$this->calculateMetrics($target, $realization),
            ];
        }

        return $items;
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
