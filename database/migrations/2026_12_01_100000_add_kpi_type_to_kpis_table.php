<?php

use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            $table->string('kpi_type', 20)->nullable()->after('user_id');
        });

        $this->backfillExistingKpiTypes();

        $unmappedCount = DB::table('kpis')->whereNull('kpi_type')->count();
        if ($unmappedCount > 0) {
            throw new RuntimeException(
                "Tidak dapat mengisi kpis.kpi_type untuk {$unmappedCount} baris kpis yang akunnya bukan divisi Marketing/Creative.",
            );
        }

        // Create the new user_id-leading unique index first so MySQL InnoDB keeps an index for kpis.user_id FK.
        Schema::table('kpis', function (Blueprint $table) {
            $table->string('kpi_type', 20)->nullable(false)->change();
            $table->unique(
                ['user_id', 'kpi_type', 'app', 'type', 'work_date'],
                'kpis_user_kpi_type_app_type_work_date_unique',
            );
        });

        Schema::table('kpis', function (Blueprint $table) {
            $table->dropUnique('kpis_user_app_type_work_date_unique');
        });
    }

    public function down(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            $table->unique(
                ['user_id', 'app', 'type', 'work_date'],
                'kpis_user_app_type_work_date_unique',
            );
        });

        Schema::table('kpis', function (Blueprint $table) {
            $table->dropUnique('kpis_user_kpi_type_app_type_work_date_unique');
            $table->dropColumn('kpi_type');
        });
    }

    private function backfillExistingKpiTypes(): void
    {
        $rows = DB::table('kpis')
            ->join('accounts', 'accounts.id', '=', 'kpis.user_id')
            ->leftJoin('divisions', 'divisions.id', '=', 'accounts.division_id')
            ->whereNull('kpis.kpi_type')
            ->get([
                'kpis.id',
                'divisions.code_division',
                'divisions.name as division_name',
            ]);

        foreach ($rows as $row) {
            $kpiType = CreativeDeskDashboardFilter::kpiTypeForDivision(
                $row->code_division !== null ? (string) $row->code_division : null,
                $row->division_name !== null ? (string) $row->division_name : null,
            );

            if ($kpiType !== null) {
                DB::table('kpis')->where('id', $row->id)->update(['kpi_type' => $kpiType]);
            }
        }
    }
};
