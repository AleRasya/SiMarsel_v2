<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->migrateCalendarPlansUp();
        $this->migrateCalendarPlanDivisionsUp();
        $this->migrateKpisUp();
        $this->migrateUserAppsUp();
        $this->migrateFootageUp();
        $this->migrateDriveFoldersUp();
    }

    public function down(): void
    {
        $this->migrateDriveFoldersDown();
        $this->migrateFootageDown();
        $this->migrateUserAppsDown();
        $this->migrateKpisDown();
        $this->migrateCalendarPlanDivisionsDown();
        $this->migrateCalendarPlansDown();
    }

    private function migrateCalendarPlansUp(): void
    {
        if (! Schema::hasTable('calendar_plans') || (Schema::hasColumn('calendar_plans', 'platform_id') && ! Schema::hasColumn('calendar_plans', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plans', 'platform_id')) {
            Schema::table('calendar_plans', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('app');
            });
        }

        $this->backfillPlatformIds('calendar_plans');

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

    private function migrateCalendarPlansDown(): void
    {
        if (! Schema::hasTable('calendar_plans') || (Schema::hasColumn('calendar_plans', 'app') && ! Schema::hasColumn('calendar_plans', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plans', 'app')) {
            Schema::table('calendar_plans', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('platform_id');
            });
        }

        $this->backfillLegacyAppIds('calendar_plans');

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

    private function migrateCalendarPlanDivisionsUp(): void
    {
        if (! Schema::hasTable('calendar_plan_divisions') || (Schema::hasColumn('calendar_plan_divisions', 'platform_id') && ! Schema::hasColumn('calendar_plan_divisions', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plan_divisions', 'platform_id')) {
            Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('app');
            });
        }

        $this->backfillPlatformIds('calendar_plan_divisions');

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

    private function migrateCalendarPlanDivisionsDown(): void
    {
        if (! Schema::hasTable('calendar_plan_divisions') || (Schema::hasColumn('calendar_plan_divisions', 'app') && ! Schema::hasColumn('calendar_plan_divisions', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('calendar_plan_divisions', 'app')) {
            Schema::table('calendar_plan_divisions', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('platform_id');
            });
        }

        $this->backfillLegacyAppIds('calendar_plan_divisions');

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

    private function migrateKpisUp(): void
    {
        if (! Schema::hasTable('kpis') || (Schema::hasColumn('kpis', 'platform_id') && ! Schema::hasColumn('kpis', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('kpis', 'platform_id')) {
            Schema::table('kpis', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('kpi_type');
            });
        }

        $this->backfillPlatformIds('kpis');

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

    private function migrateKpisDown(): void
    {
        if (! Schema::hasTable('kpis') || (Schema::hasColumn('kpis', 'app') && ! Schema::hasColumn('kpis', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('kpis', 'app')) {
            Schema::table('kpis', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('kpi_type');
            });
        }

        $this->backfillLegacyAppIds('kpis');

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

    private function migrateUserAppsUp(): void
    {
        if (! Schema::hasTable('user_apps') || (Schema::hasColumn('user_apps', 'platform_id') && ! Schema::hasColumn('user_apps', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('user_apps', 'platform_id')) {
            Schema::table('user_apps', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('user_id');
            });
        }

        $this->backfillPlatformIds('user_apps');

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

    private function migrateUserAppsDown(): void
    {
        if (! Schema::hasTable('user_apps') || (Schema::hasColumn('user_apps', 'app') && ! Schema::hasColumn('user_apps', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('user_apps', 'app')) {
            Schema::table('user_apps', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('user_id');
            });
        }

        $this->backfillLegacyAppIds('user_apps');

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

    private function migrateFootageUp(): void
    {
        if (! Schema::hasTable('footage') || (Schema::hasColumn('footage', 'platform_id') && ! Schema::hasColumn('footage', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('footage', 'platform_id')) {
            Schema::table('footage', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('content_id');
            });
        }

        $this->backfillPlatformIds('footage');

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

    private function migrateFootageDown(): void
    {
        if (! Schema::hasTable('footage') || (Schema::hasColumn('footage', 'app') && ! Schema::hasColumn('footage', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('footage', 'app')) {
            Schema::table('footage', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('content_id');
            });
        }

        $this->backfillLegacyAppIds('footage');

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

    private function migrateDriveFoldersUp(): void
    {
        if (! Schema::hasTable('drive_folders') || (Schema::hasColumn('drive_folders', 'platform_id') && ! Schema::hasColumn('drive_folders', 'app'))) {
            return;
        }

        if (! Schema::hasColumn('drive_folders', 'platform_id')) {
            Schema::table('drive_folders', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_id')->nullable()->after('app');
            });
        }

        $this->backfillPlatformIds('drive_folders');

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

    private function migrateDriveFoldersDown(): void
    {
        if (! Schema::hasTable('drive_folders') || (Schema::hasColumn('drive_folders', 'app') && ! Schema::hasColumn('drive_folders', 'platform_id'))) {
            return;
        }

        if (! Schema::hasColumn('drive_folders', 'app')) {
            Schema::table('drive_folders', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('platform_id');
            });
        }

        $this->backfillLegacyAppIds('drive_folders');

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

    private function backfillPlatformIds(string $table): void
    {
        $distinctApps = DB::table($table)
            ->whereNull('platform_id')
            ->distinct()
            ->pluck('app');

        if ($distinctApps->isEmpty()) {
            return;
        }

        $platformByKey = [];
        foreach (DB::table('platforms')->select(['id', 'slug', 'name'])->orderBy('id')->get() as $platform) {
            foreach ([$platform->slug, $platform->name] as $candidate) {
                $normalized = $this->normalizeKey((string) $candidate);
                if ($normalized !== '' && ! array_key_exists($normalized, $platformByKey)) {
                    $platformByKey[$normalized] = (int) $platform->id;
                }
            }
        }

        $options = Schema::hasTable('options')
            ? DB::table('options')->where('key', 'app')->select(['id', 'label', 'category'])->get()->keyBy('id')
            : collect();

        $updatesByApp = [];
        $unmapped = [];

        foreach ($distinctApps as $rawApp) {
            $appId = (string) $rawApp;
            $option = $options->get($appId);
            $candidates = array_filter([
                $option?->label,
                $option?->category,
                $appId,
            ], fn ($v) => is_string($v) && trim($v) !== '');

            $matchedPlatformId = null;
            foreach ($candidates as $candidate) {
                $normalized = $this->normalizeKey((string) $candidate);
                if ($normalized !== '' && array_key_exists($normalized, $platformByKey)) {
                    $matchedPlatformId = $platformByKey[$normalized];
                    break;
                }
            }

            if ($matchedPlatformId === null) {
                $label = $option?->label ?? '-';
                $unmapped[] = "{$table} (app={$appId}, label={$label})";

                continue;
            }

            $updatesByApp[$appId] = $matchedPlatformId;
        }

        if ($unmapped !== []) {
            throw new RuntimeException(
                'Data berikut belum memiliki pasangan pada Master Platform (platforms): '.implode(', ', $unmapped)
                .'. Pastikan data Master Platform tersedia sebelum mengganti app menjadi platform_id.',
            );
        }

        foreach ($updatesByApp as $appId => $platformId) {
            DB::table($table)
                ->where('app', $appId)
                ->whereNull('platform_id')
                ->update(['platform_id' => $platformId]);
        }
    }

    private function backfillLegacyAppIds(string $table): void
    {
        $distinctPlatforms = DB::table($table)
            ->whereNull('app')
            ->distinct()
            ->pluck('platform_id');

        if ($distinctPlatforms->isEmpty()) {
            return;
        }

        $optionByKey = [];
        if (Schema::hasTable('options')) {
            foreach (DB::table('options')->where('key', 'app')->select(['id', 'label', 'category'])->orderBy('sort')->orderBy('id')->get() as $option) {
                foreach ([$option->label, $option->category] as $candidate) {
                    $normalized = $this->normalizeKey((string) $candidate);
                    if ($normalized !== '' && ! array_key_exists($normalized, $optionByKey)) {
                        $optionByKey[$normalized] = (string) $option->id;
                    }
                }
            }
        }

        $platforms = DB::table('platforms')->select(['id', 'slug', 'name'])->get()->keyBy('id');
        $updatesByPlatform = [];
        $unmapped = [];

        foreach ($distinctPlatforms as $rawPlatformId) {
            $platformId = (int) $rawPlatformId;
            $platform = $platforms->get($platformId);
            $candidates = array_filter([
                $platform?->name,
                $platform?->slug,
            ], fn ($v) => is_string($v) && trim($v) !== '');

            $matchedAppId = null;
            foreach ($candidates as $candidate) {
                $normalized = $this->normalizeKey((string) $candidate);
                if ($normalized !== '' && array_key_exists($normalized, $optionByKey)) {
                    $matchedAppId = $optionByKey[$normalized];
                    break;
                }
            }

            if ($matchedAppId === null) {
                $name = $platform?->name ?? '-';
                $unmapped[] = "{$table} (platform_id={$platformId}, name={$name})";

                continue;
            }

            $updatesByPlatform[$platformId] = $matchedAppId;
        }

        if ($unmapped !== []) {
            throw new RuntimeException(
                'Data berikut belum memiliki pasangan pada options(key=app) untuk rollback: '.implode(', ', $unmapped),
            );
        }

        foreach ($updatesByPlatform as $platformId => $appId) {
            DB::table($table)
                ->where('platform_id', $platformId)
                ->whereNull('app')
                ->update(['app' => $appId]);
        }
    }

    private function normalizeKey(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $value));
    }
};
