<?php

namespace App\Services;

use App\Models\Account;
use App\Models\CalendarPlanDivision;
use App\Models\Division;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class CreativeDeskTargetService
{
    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function upsertSharedTarget(array $validated): array
    {
        $platformId = (int) $validated['platform_id'];
        $type = (string) $validated['type'];
        $date = (string) $validated['date'];
        $amount = (int) $validated['amount'];
        $divisions = array_values($validated['divisions']);

        return DB::transaction(function () use ($platformId, $type, $date, $amount, $divisions): array {
            $now = now();

            $existingPlan = DB::table('calendar_plans')
                ->where('platform_id', $platformId)
                ->where('type', $type)
                ->where('date', $date)
                ->lockForUpdate()
                ->first();

            if ($existingPlan !== null) {
                DB::table('calendar_plans')
                    ->where('platform_id', $platformId)
                    ->where('type', $type)
                    ->where('date', $date)
                    ->update([
                        'amount' => $amount,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('calendar_plans')->insert([
                    'platform_id' => $platformId,
                    'type' => $type,
                    'date' => $date,
                    'amount' => $amount,
                    'color' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            CalendarPlanDivision::query()
                ->where('platform_id', $platformId)
                ->where('type', $type)
                ->where('date', $date)
                ->delete();

            foreach ($divisions as $row) {
                CalendarPlanDivision::query()->create([
                    'platform_id' => $platformId,
                    'type' => $type,
                    'date' => $date,
                    'division_id' => (int) $row['division_id'],
                    'amount' => (int) $row['amount'],
                ]);
            }

            $plan = DB::table('calendar_plans')
                ->where('platform_id', $platformId)
                ->where('type', $type)
                ->where('date', $date)
                ->first();

            $savedDivisions = CalendarPlanDivision::query()
                ->with('division')
                ->where('platform_id', $platformId)
                ->where('type', $type)
                ->where('date', $date)
                ->orderBy('division_id')
                ->get();

            $divisionTotal = array_sum(array_map(fn (array $row): int => (int) $row['amount'], $divisions));
            $warnings = $divisionTotal !== $amount
                ? ["Total pembagian divisi ({$divisionTotal}) tidak sama dengan target bersama ({$amount})."]
                : [];

            // Only slots that already have individual targets are compared, so setting the shared target first stays quiet.
            foreach (CreativeDeskDashboardFilter::KPI_TYPES as $kpiType) {
                if ($this->individualTargetTotal($kpiType, $platformId, $type, $date) !== null) {
                    array_push($warnings, ...$this->individualAllocationWarnings($kpiType, $platformId, $type, $date));
                }
            }

            return [
                'data' => [
                    'platform_id' => $platformId,
                    'type' => $type,
                    'date' => $date,
                    'amount' => $amount,
                    'color' => $plan?->color,
                    'divisions' => $savedDivisions->map(fn (CalendarPlanDivision $row): array => [
                        'division_id' => $row->division_id,
                        'division' => $row->division !== null ? [
                            'id' => $row->division->id,
                            'code_division' => $row->division->code_division,
                            'name' => $row->division->name,
                        ] : null,
                        'amount' => $row->amount,
                    ])->values()->all(),
                ],
                'warnings' => $warnings,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function upsertIndividualTarget(array $validated, Account $actor): array
    {
        $actor->loadMissing(['role', 'division']);

        $accountId = (int) $validated['account_id'];
        $kpiType = (string) $validated['kpi_type'];
        $platformId = (int) $validated['platform_id'];
        $type = (string) $validated['type'];
        $workDate = (string) $validated['work_date'];
        $amount = (int) $validated['amount'];

        $targetAccount = Account::query()->with('division')->findOrFail($accountId);

        $actorIsMarketing = $actor->division !== null
            && CreativeDeskDashboardFilter::isMarketingDivision($actor->division->code_division);
        $actorIsCreative = $actor->division !== null
            && CreativeDeskDashboardFilter::isCreativeDivision($actor->division->code_division);

        $targetIsMarketing = $targetAccount->division !== null
            && CreativeDeskDashboardFilter::isMarketingDivision($targetAccount->division->code_division);
        $targetIsCreative = $targetAccount->division !== null
            && CreativeDeskDashboardFilter::isCreativeDivision($targetAccount->division->code_division);

        if ($actor->isAdmin() || $actor->isManager()) {
            $kpiMatchesTarget = ($kpiType === CreativeDeskDashboardFilter::KPI_TYPE_MARKETING && $targetIsMarketing)
                || ($kpiType === CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE && $targetIsCreative);

            if (! $kpiMatchesTarget) {
                throw new AuthorizationException('Target individu hanya untuk staff Marketing dengan kpi_type marketing atau staff Creative dengan kpi_type creative.');
            }
        } elseif (! $actor->isSupervisor() || (! $actorIsMarketing && ! $actorIsCreative)) {
            throw new AuthorizationException('Hanya Admin, Manager, atau Supervisor divisi Creative atau Marketing yang dapat mengatur target individu.');
        } elseif ($actorIsMarketing && ($kpiType !== CreativeDeskDashboardFilter::KPI_TYPE_MARKETING || ! $targetIsMarketing)) {
            throw new AuthorizationException('Supervisor Marketing hanya dapat mengatur target individu untuk staff divisi Marketing dengan kpi_type marketing.');
        } elseif ($actorIsCreative && ($kpiType !== CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE || ! $targetIsCreative)) {
            throw new AuthorizationException('Supervisor Creative hanya dapat mengatur target individu untuk staff divisi Creative dengan kpi_type creative.');
        }

        return DB::transaction(function () use ($accountId, $kpiType, $platformId, $type, $workDate, $amount): array {
            $now = now();

            $existing = DB::table('kpis')
                ->where('user_id', $accountId)
                ->where('kpi_type', $kpiType)
                ->where('platform_id', $platformId)
                ->where('type', $type)
                ->where('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                DB::table('kpis')
                    ->where('id', $existing->id)
                    ->update([
                        'upload_date' => $workDate,
                        'amount' => $amount,
                        'updated_at' => $now,
                    ]);

                $kpiId = (int) $existing->id;
            } else {
                $kpiId = (int) DB::table('kpis')->insertGetId([
                    'user_id' => $accountId,
                    'kpi_type' => $kpiType,
                    'platform_id' => $platformId,
                    'type' => $type,
                    'work_date' => $workDate,
                    // kpis.upload_date is NOT NULL; it mirrors the target slot so work_date stays the only period reference.
                    'upload_date' => $workDate,
                    'amount' => $amount,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return [
                'data' => [
                    'id' => $kpiId,
                    'account_id' => $accountId,
                    'kpi_type' => $kpiType,
                    'platform_id' => $platformId,
                    'type' => $type,
                    'work_date' => $workDate,
                    'amount' => $amount,
                ],
                'warnings' => $this->individualAllocationWarnings($kpiType, $platformId, $type, $workDate),
            ];
        });
    }

    /**
     * Sum of individual targets for one KPI type on a target slot, or null when none exist.
     */
    private function individualTargetTotal(string $kpiType, int $platformId, string $type, string $date): ?int
    {
        $query = DB::table('kpis')
            ->where('kpi_type', $kpiType)
            ->where('platform_id', $platformId)
            ->where('type', $type)
            ->where('work_date', $date);

        return $query->exists() ? (int) $query->sum('amount') : null;
    }

    /**
     * Warn (never block) when individual targets of a division do not match its allocation on the same slot.
     *
     * @return list<string>
     */
    private function individualAllocationWarnings(string $kpiType, int $platformId, string $type, string $date): array
    {
        $divisionCode = $kpiType === CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE
            ? Division::CODE_CREATIVE
            : Division::CODE_MARKETING;
        $divisionLabel = $kpiType === CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE ? 'Creative' : 'Marketing';

        $allocationRows = CalendarPlanDivision::query()
            ->join('divisions', 'divisions.id', '=', 'calendar_plan_divisions.division_id')
            ->where('calendar_plan_divisions.platform_id', $platformId)
            ->where('calendar_plan_divisions.type', $type)
            ->where('calendar_plan_divisions.date', $date)
            ->get(['divisions.code_division', 'calendar_plan_divisions.amount'])
            ->filter(fn ($row): bool => strtoupper(trim((string) $row->code_division)) === $divisionCode);

        $individualTotal = (int) $this->individualTargetTotal($kpiType, $platformId, $type, $date);

        if ($allocationRows->isEmpty()) {
            return ["Alokasi divisi {$divisionLabel} untuk slot target ini belum diatur, sehingga total target individu ({$individualTotal}) belum dapat dibandingkan."];
        }

        $allocation = (int) $allocationRows->sum('amount');

        return $individualTotal !== $allocation
            ? ["Total target individu {$divisionLabel} ({$individualTotal}) tidak sama dengan alokasi divisi {$divisionLabel} ({$allocation})."]
            : [];
    }
}
