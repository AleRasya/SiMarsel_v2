<?php

use App\Support\LegacyAppPlatformMapper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contents')) {
            return;
        }

        if (Schema::hasColumn('contents', 'platform_id') && ! Schema::hasColumn('contents', 'app')) {
            return;
        }

        $mapper = new LegacyAppPlatformMapper;
        $mapping = [];
        if (Schema::hasColumn('contents', 'app')) {
            $mapping = $mapper->planContentsToPlatforms();
            // Pre-validate all companion tables before dropping contents.app so a 000002 failure never leaves partial schema changes.
            $mapper->planTablesToPlatforms(LegacyAppPlatformMapper::COMPANION_TABLES);
        }

        if (! Schema::hasColumn('contents', 'platform_id')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->foreignId('platform_id')->nullable()->after('title');
            });
        }

        if (Schema::hasColumn('contents', 'app')) {
            $mapper->applyPlatformsToTable('contents', $mapping);
        }

        Schema::table('contents', function (Blueprint $table): void {
            $table->unsignedBigInteger('platform_id')->nullable(false)->change();
            $table->foreign('platform_id')->references('id')->on('platforms')->restrictOnDelete();
            $table->index(['platform_id', 'type', 'archived'], 'contents_platform_type_archived_index');
        });

        if (Schema::hasColumn('contents', 'app')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->dropForeign(['app']);
            });

            if (Schema::hasIndex('contents', 'contents_app_type_archived_index')) {
                Schema::table('contents', function (Blueprint $table): void {
                    $table->dropIndex('contents_app_type_archived_index');
                });
            }

            Schema::table('contents', function (Blueprint $table): void {
                $table->dropColumn('app');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('contents')) {
            return;
        }

        if (Schema::hasColumn('contents', 'app') && ! Schema::hasColumn('contents', 'platform_id')) {
            return;
        }

        $mapper = new LegacyAppPlatformMapper;
        $mapping = Schema::hasColumn('contents', 'platform_id')
            ? $mapper->planContentsToLegacyApps()
            : [];

        if (! Schema::hasColumn('contents', 'app')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('title');
            });
        }

        if (Schema::hasColumn('contents', 'platform_id')) {
            $mapper->applyLegacyAppsToTable('contents', $mapping);
        }

        Schema::table('contents', function (Blueprint $table): void {
            $table->string('app', 64)->nullable(false)->change();
            $table->foreign('app')->references('id')->on('options')->restrictOnDelete();
            $table->index(['app', 'type', 'archived'], 'contents_app_type_archived_index');
        });

        if (Schema::hasColumn('contents', 'platform_id')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->dropForeign(['platform_id']);
            });

            if (Schema::hasIndex('contents', 'contents_platform_type_archived_index')) {
                Schema::table('contents', function (Blueprint $table): void {
                    $table->dropIndex('contents_platform_type_archived_index');
                });
            }

            Schema::table('contents', function (Blueprint $table): void {
                $table->dropColumn('platform_id');
            });
        }
    }
};
