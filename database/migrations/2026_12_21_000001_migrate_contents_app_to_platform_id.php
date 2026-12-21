<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

        if (! Schema::hasColumn('contents', 'platform_id')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->foreignId('platform_id')->nullable()->after('title');
            });
        }

        if (Schema::hasColumn('contents', 'app')) {
            $this->backfillPlatformIds();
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

        if (! Schema::hasColumn('contents', 'app')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->string('app', 64)->nullable()->after('title');
            });
        }

        if (Schema::hasColumn('contents', 'platform_id')) {
            $this->backfillLegacyAppIds();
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

    private function backfillPlatformIds(): void
    {
        $pending = DB::table('contents')
            ->whereNull('platform_id')
            ->select(['id', 'app'])
            ->orderBy('id')
            ->get();

        if ($pending->isEmpty()) {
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

        foreach ($pending as $row) {
            $appId = (string) $row->app;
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
                $unmapped[] = "#{$row->id} (app={$appId}, label={$label})";

                continue;
            }

            $updatesByApp[$appId] = $matchedPlatformId;
        }

        if ($unmapped !== []) {
            throw new RuntimeException(
                'Konten berikut belum memiliki pasangan pada Master Platform (platforms): '.implode(', ', $unmapped)
                .'. Pastikan data Master Platform tersedia sebelum mengganti contents.app menjadi contents.platform_id.',
            );
        }

        foreach ($updatesByApp as $appId => $platformId) {
            DB::table('contents')
                ->where('app', $appId)
                ->whereNull('platform_id')
                ->update(['platform_id' => $platformId]);
        }
    }

    private function backfillLegacyAppIds(): void
    {
        $pending = DB::table('contents')
            ->whereNull('app')
            ->select(['id', 'platform_id'])
            ->orderBy('id')
            ->get();

        if ($pending->isEmpty()) {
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

        foreach ($pending as $row) {
            $platformId = (int) $row->platform_id;
            $platform = $platforms->get($platformId);
            $candidates = array_filter([
                $platform?->slug,
                $platform?->name,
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
                $unmapped[] = "#{$row->id} (platform_id={$platformId}, name={$name})";

                continue;
            }

            $updatesByPlatform[$platformId] = $matchedAppId;
        }

        if ($unmapped !== []) {
            throw new RuntimeException(
                'Konten berikut tidak dapat dikembalikan ke options(key=app): '.implode(', ', $unmapped).'.',
            );
        }

        foreach ($updatesByPlatform as $platformId => $appId) {
            DB::table('contents')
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
