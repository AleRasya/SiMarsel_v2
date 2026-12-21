<?php

use App\Support\LegacyAppPlatformMapper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'calendar_plans',
        'calendar_plan_divisions',
        'kpis',
        'user_apps',
        'footage',
        'drive_folders',
    ];

    public function up(): void
    {
        $mapper = new LegacyAppPlatformMapper;
        $plans = $mapper->planTablesToPlatforms(self::TABLES);

        $this->migrateCalendarPlansUp($mapper, $plans['calendar_plans'] ?? []);
        $this->migrateCalendarPlanDivisionsUp($mapper, $plans['calendar_plan_divisions'] ?? []);
        $this->migrateKpisUp($mapper, $plans['kpis'] ?? []);
        $this->migrateUserAppsUp($mapper, $plans['user_apps'] ?? []);
        $this->migrateFootageUp($mapper, $plans['footage'] ?? []);
        $this->migrateDriveFoldersUp($mapper, $plans['drive_folders'] ?? []);
    }

    public function down(): void
    {
        $mapper = new LegacyAppPlatformMapper;
        $plans = $mapper->planTablesToLegacyApps(self::TABLES);

        $this->migrateDriveFoldersDown($mapper, $plans['drive_folders'] ?? []);
        $this->migrateFootageDown($mapper, $plans['footage'] ?? []);
        $this->migrateUserAppsDown($mapper, $plans['user_apps'] ?? []);
        $this->migrateKpisDown($mapper, $plans['kpis'] ?? []);
        $this->migrateCalendarPlanDivisionsDown($mapper, $plans['calendar_plan_divisions'] ?? []);
        $this->migrateCalendarPlansDown($mapper, $plans['calendar_plans'] ?? []);
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function migrateCalendarPlansUp(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('calendar_plans') || (Schema::hasColumn('calendar_plans', 'platform_id') && ! Schema::hasColumn('calendar_plans', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plans', 'platform_id')) {
            Schema::table('calendar_plans', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('app');
            });
        }

        $mapper->applyPlatformsToTable('calendar_plans', $mapping);

        Schema::table('calendar_plans', function (Blueprint $table): void {
            $table->dropPrimary();
        });

        Schema::table('calendar_plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->dropColumn('app');
            $table->primary(['platform_id', 'type', 'date']);
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
        });
    }

    /**
     * @param  array<int, string>  $mapping
     */
    private function migrateCalendarPlansDown(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('calendar_plans') || (Schema::hasColumn('calendar_plans', 'app') && ! Schema::hasColumn('calendar_plans', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plans', 'app')) {
            Schema::table('calendar_plans', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('platform_id');
            });
        }

        $mapper->applyLegacyAppsToTable('calendar_plans', $mapping);

        Schema::table('calendar_plans', function (Blueprint $table): void {
            $table->dropForeign(['platform_id']);
            $table->dropPrimary();
        });

        Schema::table('calendar_plans', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->dropColumn('platform_id');
            $table->primary(['app', 'type', 'date']);
        });
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function migrateCalendarPlanDivisionsUp(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('calendar_plan_divisions') || (Schema::hasColumn('calendar_plan_divisions', 'platform_id') && ! Schema::hasColumn('calendar_plan_divisions', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plan_divisions', 'platform_id')) {
            Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('app');
            });
        }

        $mapper->applyPlatformsToTable('calendar_plan_divisions', $mapping);

        Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
            $table->dropUnique('calendar_plan_divisions_slot_division_unique');
        });

        Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->dropColumn('app');
            $table->unique(['platform_id', 'type', 'date', 'division_id'], 'calendar_plan_divisions_slot_division_unique');
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
        });
    }

    /**
     * @param  array<int, string>  $mapping
     */
    private function migrateCalendarPlanDivisionsDown(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('calendar_plan_divisions') || (Schema::hasColumn('calendar_plan_divisions', 'app') && ! Schema::hasColumn('calendar_plan_divisions', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plan_divisions', 'app')) {
            Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('platform_id');
            });
        }

        $mapper->applyLegacyAppsToTable('calendar_plan_divisions', $mapping);

        Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
            $table->dropForeign(['platform_id']);
            $table->dropUnique('calendar_plan_divisions_slot_division_unique');
        });

        Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->dropColumn('platform_id');
            $table->unique(['app', 'type', 'date', 'division_id'], 'calendar_plan_divisions_slot_division_unique');
        });
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function migrateKpisUp(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('kpis') || (Schema::hasColumn('kpis', 'platform_id') && ! Schema::hasColumn('kpis', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('kpis', 'platform_id')) {
            Schema::table('kpis', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('kpi_type');
            });
        }

        $mapper->applyPlatformsToTable('kpis', $mapping);

        // Add user_id-leading unique before dropping old unique so InnoDB keeps user_id FK indexed.
        Schema::table('kpis', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
            $table->unique(
                ['user_id', 'kpi_type', 'platform_id', 'type', 'work_date'],
                'kpis_user_kpi_type_platform_type_work_date_unique',
            );
            $table->index(['platform_id', 'type', 'work_date'], 'kpis_platform_type_work_date_index');
        });

        Schema::table('kpis', function (Blueprint $table): void {
            $table->dropUnique('kpis_user_kpi_type_app_type_work_date_unique');
            $table->dropIndex('kpis_app_type_work_date_index');
            $table->dropColumn('app');
        });
    }

    /**
     * @param  array<int, string>  $mapping
     */
    private function migrateKpisDown(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('kpis') || (Schema::hasColumn('kpis', 'app') && ! Schema::hasColumn('kpis', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('kpis', 'app')) {
            Schema::table('kpis', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('kpi_type');
            });
        }

        $mapper->applyLegacyAppsToTable('kpis', $mapping);

        Schema::table('kpis', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->unique(
                ['user_id', 'kpi_type', 'app', 'type', 'work_date'],
                'kpis_user_kpi_type_app_type_work_date_unique',
            );
            $table->index(['app', 'type', 'work_date'], 'kpis_app_type_work_date_index');
        });

        Schema::table('kpis', function (Blueprint $table): void {
            $table->dropForeign(['platform_id']);
            $table->dropUnique('kpis_user_kpi_type_platform_type_work_date_unique');
            $table->dropIndex('kpis_platform_type_work_date_index');
            $table->dropColumn('platform_id');
        });
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function migrateUserAppsUp(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('user_apps') || (Schema::hasColumn('user_apps', 'platform_id') && ! Schema::hasColumn('user_apps', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('user_apps', 'platform_id')) {
            Schema::table('user_apps', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('user_id');
            });
        }

        $mapper->applyPlatformsToTable('user_apps', $mapping);

        // Keep user_id indexed for InnoDB FK while swapping primary key.
        Schema::table('user_apps', function (Blueprint $table): void {
            $table->index('user_id', 'user_apps_user_id_tmp_index');
            $table->dropForeign(['app']);
            $table->dropIndex('user_apps_app_index');
            $table->dropPrimary();
        });

        Schema::table('user_apps', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->dropColumn('app');
            $table->primary(['user_id', 'platform_id']);
            $table->index('platform_id', 'user_apps_platform_id_index');
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
        });

        Schema::table('user_apps', function (Blueprint $table): void {
            $table->dropIndex('user_apps_user_id_tmp_index');
        });
    }

    /**
     * @param  array<int, string>  $mapping
     */
    private function migrateUserAppsDown(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('user_apps') || (Schema::hasColumn('user_apps', 'app') && ! Schema::hasColumn('user_apps', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('user_apps', 'app')) {
            Schema::table('user_apps', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('user_id');
            });
        }

        $mapper->applyLegacyAppsToTable('user_apps', $mapping);

        Schema::table('user_apps', function (Blueprint $table): void {
            $table->index('user_id', 'user_apps_user_id_tmp_index');
            $table->dropForeign(['platform_id']);
            $table->dropIndex('user_apps_platform_id_index');
            $table->dropPrimary();
        });

        Schema::table('user_apps', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->dropColumn('platform_id');
            $table->primary(['user_id', 'app']);
            $table->index('app', 'user_apps_app_index');
            $table->foreign('app')->references('id')->on('options')->restrictOnDelete();
        });

        Schema::table('user_apps', function (Blueprint $table): void {
            $table->dropIndex('user_apps_user_id_tmp_index');
        });
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function migrateFootageUp(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('footage') || (Schema::hasColumn('footage', 'platform_id') && ! Schema::hasColumn('footage', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('footage', 'platform_id')) {
            Schema::table('footage', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('content_id');
            });
        }

        $mapper->applyPlatformsToTable('footage', $mapping);

        Schema::table('footage', function (Blueprint $table): void {
            $table->dropForeign(['app']);
            $table->dropIndex('footage_scope_index');
        });

        Schema::table('footage', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->dropColumn('app');
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
            $table->index(['platform_id', 'type'], 'footage_scope_index');
        });
    }

    /**
     * @param  array<int, string>  $mapping
     */
    private function migrateFootageDown(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('footage') || (Schema::hasColumn('footage', 'app') && ! Schema::hasColumn('footage', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('footage', 'app')) {
            Schema::table('footage', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('content_id');
            });
        }

        $mapper->applyLegacyAppsToTable('footage', $mapping);

        Schema::table('footage', function (Blueprint $table): void {
            $table->dropForeign(['platform_id']);
            $table->dropIndex('footage_scope_index');
        });

        Schema::table('footage', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->dropColumn('platform_id');
            $table->foreign('app')->references('id')->on('options')->restrictOnDelete();
            $table->index(['app', 'type'], 'footage_scope_index');
        });
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function migrateDriveFoldersUp(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('drive_folders') || (Schema::hasColumn('drive_folders', 'platform_id') && ! Schema::hasColumn('drive_folders', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('drive_folders', 'platform_id')) {
            Schema::table('drive_folders', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('app');
            });
        }

        $mapper->applyPlatformsToTable('drive_folders', $mapping);

        Schema::table('drive_folders', function (Blueprint $table): void {
            $table->dropForeign(['app']);
            $table->dropPrimary();
        });

        Schema::table('drive_folders', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->dropColumn('app');
            $table->primary(['platform_id', 'type']);
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
        });
    }

    /**
     * @param  array<int, string>  $mapping
     */
    private function migrateDriveFoldersDown(LegacyAppPlatformMapper $mapper, array $mapping): void
    {
        if (! Schema::hasTable('drive_folders') || (Schema::hasColumn('drive_folders', 'app') && ! Schema::hasColumn('drive_folders', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('drive_folders', 'app')) {
            Schema::table('drive_folders', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('platform_id');
            });
        }

        $mapper->applyLegacyAppsToTable('drive_folders', $mapping);

        Schema::table('drive_folders', function (Blueprint $table): void {
            $table->dropForeign(['platform_id']);
            $table->dropPrimary();
        });

        Schema::table('drive_folders', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->dropColumn('platform_id');
            $table->primary(['app', 'type']);
            $table->foreign('app')->references('id')->on('options')->restrictOnDelete();
        });
    }
};
