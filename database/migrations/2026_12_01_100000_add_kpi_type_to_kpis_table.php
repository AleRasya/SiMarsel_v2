<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Create the new user_id-leading unique index before dropping the old one so MySQL InnoDB keeps an index for kpis.user_id FK.
        Schema::table('kpis', function (Blueprint $table) {
            $table->string('kpi_type', 20)->after('user_id');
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
};
