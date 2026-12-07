<?php

namespace App\Services;

use App\Models\Account;
use App\Models\CalendarPlanDivision;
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
        $app = (string) $validated['app'];
        $type = (string) $validated['type'];
        $date = (string) $validated['date'];
        $amount = (int) $validated['amount'];
        $divisions = array_values($validated['divisions']);

        return DB::transaction(function () use ($app, $type, $date, $amount, $divisions): array {
            $now = now();

            $existingPlan = DB::table('calendar_plans')
                ->where('app', $app)
                ->where('type', $type)
                ->where('date', $date)
                ->lockForUpdate()
                ->first();

            if ($existingPlan !== null) {
                DB::table('calendar_plans')
                    ->where('app', $app)
                    ->where('type', $type)
                    ->where('date', $date)
                    ->update([
                        'amount' => $amount,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('calendar_plans')->insert([
                    'app' => $app,
                    'type' => $type,
                    'date' => $date,
                    'amount' => $amount,
                    'color' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            CalendarPlanDivision::query()
                ->where('app', $app)
                ->where('type', $type)
                ->where('date', $date)
                ->delete();

            foreach ($divisions as $row) {
                CalendarPlanDivision::query()->create([
                    'app' => $app,
                    'type' => $type,
                    'date' => $date,
                    'division_id' => (int) $row['division_id'],
                    'amount' => (int) $row['amount'],
                ]);
            }

            $plan = DB::table('calendar_plans')
                ->where('app', $app)
                ->where('type', $type)
                ->where('date', $date)
                ->first();

            $savedDivisions = CalendarPlanDivision::query()
                ->with('division')
                ->where('app', $app)
                ->where('type', $type)
                ->where('date', $date)
                ->orderBy('division_id')
                ->get();

            $divisionTotal = array_sum(array_map(fn (array $row): int => (int) $row['amount'], $divisions));
            $warnings = $divisionTotal !== $amount
                ? ["Total pembagian divisi ({$divisionTotal}) tidak sama dengan target bersama ({$amount})."]
                : [];

            return [
                'data' => [
                    'app' => $app,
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
        $app = (string) $validated['app'];
        $type = (string) $validated['type'];
        $workDate = (string) $validated['work_date'];
        $uploadDate = (string) $validated['upload_date'];
        $amount = (int) $validated['amount'];

        $targetAccount = Account::query()->with('division')->findOrFail($accountId);

        $actorIsMarketing = $actor->division !== null
            && CreativeDeskDashboardFilter::isMarketingDivision($actor->division->code_division, $actor->division->name);
        $actorIsCreative = $actor->division !== null
            && CreativeDeskDashboardFilter::isCreativeDivision($actor->division->code_division, $actor->division->name);

        $targetIsMarketing = $targetAccount->division !== null
            && CreativeDeskDashboardFilter::isMarketingDivision($targetAccount->division->code_division, $targetAccount->division->name);
        $targetIsCreative = $targetAccount->division !== null
            && CreativeDeskDashboardFilter::isCreativeDivision($targetAccount->division->code_division, $targetAccount->division->name);

        if (! $actor->isSupervisor() || (! $actorIsMarketing && ! $actorIsCreative)) {
            throw new AuthorizationException('Hanya Supervisor divisi Creative atau Marketing yang dapat mengatur target individu.');
        }

        if ($actorIsMarketing && ($kpiType !== CreativeDeskDashboardFilter::KPI_TYPE_MARKETING || ! $targetIsMarketing)) {
            throw new AuthorizationException('Supervisor Marketing hanya dapat mengatur target individu untuk staff divisi Marketing dengan kpi_type marketing.');
        }

        if ($actorIsCreative && ($kpiType !== CreativeDeskDashboardFilter::KPI_TYPE_CREATIVE || ! $targetIsCreative)) {
            throw new AuthorizationException('Supervisor Creative hanya dapat mengatur target individu untuk staff divisi Creative dengan kpi_type creative.');
        }

        return DB::transaction(function () use ($accountId, $kpiType, $app, $type, $workDate, $uploadDate, $amount): array {
            $now = now();

            $existing = DB::table('kpis')
                ->where('user_id', $accountId)
                ->where('kpi_type', $kpiType)
                ->where('app', $app)
                ->where('type', $type)
                ->where('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                DB::table('kpis')
                    ->where('id', $existing->id)
                    ->update([
                        'upload_date' => $uploadDate,
                        'amount' => $amount,
                        'updated_at' => $now,
                    ]);

                $kpiId = (int) $existing->id;
            } else {
                $kpiId = (int) DB::table('kpis')->insertGetId([
                    'user_id' => $accountId,
                    'kpi_type' => $kpiType,
                    'app' => $app,
                    'type' => $type,
                    'work_date' => $workDate,
                    'upload_date' => $uploadDate,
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
                    'app' => $app,
                    'type' => $type,
                    'work_date' => $workDate,
                    'upload_date' => $uploadDate,
                    'amount' => $amount,
                ],
            ];
        });
    }
}
