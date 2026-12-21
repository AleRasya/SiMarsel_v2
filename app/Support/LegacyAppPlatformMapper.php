<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Resolves legacy CreativeDesk `options(key='app')` references to `platforms.id` (and reverse on rollback)
 * without silent first-match guessing when names or slugs collide across platforms.
 */
class LegacyAppPlatformMapper
{
    /**
     * Companion CreativeDesk tables migrated in 2026_12_21_000002; pre-validated in 000001 before contents.app is dropped.
     *
     * @var list<string>
     */
    public const COMPANION_TABLES = [
        'calendar_plans',
        'calendar_plan_divisions',
        'kpis',
        'user_apps',
        'footage',
        'drive_folders',
    ];

    /**
     * Validate every legacy `app` value on `contents` before schema changes and return `app => platform_id`.
     *
     * @return array<string, int>
     */
    public function planContentsToPlatforms(): array
    {
        $query = DB::table('contents')->select(['id', 'app'])->orderBy('id');
        if (Schema::hasColumn('contents', 'platform_id')) {
            $query->whereNull('platform_id');
        }

        $pending = $query->get();
        if ($pending->isEmpty()) {
            return [];
        }

        $platforms = $this->loadPlatforms();
        $options = $this->loadAppOptions();

        $mapping = [];
        $unmapped = [];
        $ambiguous = [];

        foreach ($pending as $row) {
            $appId = (string) $row->app;
            $option = $options->get($appId);
            $label = $option?->label ?? '-';
            $ref = "contents#{$row->id} (app={$appId}, label={$label})";

            $resolution = $this->resolveAppToPlatform($appId, $option, $platforms);
            if ($resolution['status'] === 'unmapped') {
                $unmapped[] = $ref;

                continue;
            }
            if ($resolution['status'] === 'ambiguous') {
                $ambiguous[] = "{$ref} -> kandidat: ".$this->formatPlatformCandidates($resolution['matches']);

                continue;
            }

            $mapping[$appId] = $resolution['platform_id'];
        }

        $this->throwIfProblems($unmapped, $ambiguous, 'contents.platform_id');

        return $mapping;
    }

    /**
     * Validate all pending tables together before any DDL change and return `table => [app => platform_id]`.
     *
     * @param  list<string>  $tables
     * @return array<string, array<string, int>>
     */
    public function planTablesToPlatforms(array $tables): array
    {
        $platforms = $this->loadPlatforms();
        $options = $this->loadAppOptions();

        $plans = [];
        $unmapped = [];
        $ambiguous = [];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'app')) {
                continue;
            }
            if (Schema::hasColumn($table, 'platform_id') && ! Schema::hasColumn($table, 'app')) {
                continue;
            }

            $query = DB::table($table)->distinct()->orderBy('app');
            if (Schema::hasColumn($table, 'platform_id')) {
                $query->whereNull('platform_id');
            }

            $distinctApps = $query->pluck('app');
            $plans[$table] = [];

            foreach ($distinctApps as $rawApp) {
                $appId = (string) $rawApp;
                $option = $options->get($appId);
                $label = $option?->label ?? '-';
                $ref = "{$table} (app={$appId}, label={$label})";

                $resolution = $this->resolveAppToPlatform($appId, $option, $platforms);
                if ($resolution['status'] === 'unmapped') {
                    $unmapped[] = $ref;

                    continue;
                }
                if ($resolution['status'] === 'ambiguous') {
                    $ambiguous[] = "{$ref} -> kandidat: ".$this->formatPlatformCandidates($resolution['matches']);

                    continue;
                }

                $plans[$table][$appId] = $resolution['platform_id'];
            }
        }

        $this->throwIfProblems($unmapped, $ambiguous, 'platform_id');
        $this->assertNoDuplicateTargetGrains($plans);

        return $plans;
    }

    /**
     * Prevent composite PK / unique index collisions when two distinct legacy `app` values map to the same `platform_id`.
     *
     * @param  array<string, array<string, int>>  $plans
     */
    private function assertNoDuplicateTargetGrains(array $plans): void
    {
        $grainColumnsByTable = [
            'calendar_plans' => ['type', 'date'],
            'calendar_plan_divisions' => ['type', 'date', 'division_id'],
            'kpis' => ['user_id', 'kpi_type', 'type', 'work_date'],
            'user_apps' => ['user_id'],
            'drive_folders' => ['type'],
        ];

        $conflicts = [];

        foreach ($grainColumnsByTable as $table => $grainCols) {
            $mapping = $plans[$table] ?? [];
            if (count($mapping) < 2 || count(array_unique(array_values($mapping))) === count($mapping)) {
                continue;
            }

            $seenSlots = [];
            $rows = DB::table($table)->select(array_merge(['app'], $grainCols))->get();

            foreach ($rows as $row) {
                $appId = (string) $row->app;
                if (! array_key_exists($appId, $mapping)) {
                    continue;
                }

                $platformId = $mapping[$appId];
                $slotParts = [$platformId];
                foreach ($grainCols as $col) {
                    $slotParts[] = "{$col}=".(string) $row->{$col};
                }
                $slotKey = implode('|', $slotParts);

                if (isset($seenSlots[$slotKey]) && $seenSlots[$slotKey] !== $appId) {
                    $conflicts[] = "{$table} ({$slotKey}): {$seenSlots[$slotKey]} dan {$appId} sama-sama mengarah ke platform_id={$platformId}";
                } else {
                    $seenSlots[$slotKey] = $appId;
                }
            }
        }

        if ($conflicts !== []) {
            throw new RuntimeException(
                'Benturan grain unik setelah pemetaan platform_id: '.implode('; ', $conflicts)
                .'. Gabungkan atau perbaiki data target lama sebelum menghapus kolom app.',
            );
        }
    }

    /**
     * @param  array<string, int>  $mapping
     */
    public function applyPlatformsToTable(string $table, array $mapping): void
    {
        foreach ($mapping as $appId => $platformId) {
            DB::table($table)
                ->where('app', $appId)
                ->whereNull('platform_id')
                ->update(['platform_id' => $platformId]);
        }
    }

    /**
     * Validate every `platform_id` on `contents` before rolling back to `app`.
     *
     * @return array<int, string>
     */
    public function planContentsToLegacyApps(): array
    {
        return $this->planTablesToLegacyApps(['contents'])['contents'] ?? [];
    }

    /**
     * Validate all target tables before rolling back `platform_id` to `app`.
     *
     * @param  list<string>  $tables
     * @return array<string, array<int, string>>
     */
    public function planTablesToLegacyApps(array $tables): array
    {
        $platforms = $this->loadPlatforms()->keyBy('id');
        $options = $this->loadAppOptions()->values();

        $plans = [];
        $unmapped = [];
        $ambiguous = [];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'platform_id')) {
                continue;
            }

            $query = DB::table($table)->distinct()->orderBy('platform_id');
            if (Schema::hasColumn($table, 'app')) {
                $query->whereNull('app');
            }

            $platformIds = $query->pluck('platform_id');
            $plans[$table] = [];

            foreach ($platformIds as $rawPlatformId) {
                $platformId = (int) $rawPlatformId;
                $platform = $platforms->get($platformId);
                $name = $platform?->name ?? '-';
                $ref = "{$table} (platform_id={$platformId}, name={$name})";

                $resolution = $this->resolvePlatformToApp($platform, $options);
                if ($resolution['status'] === 'unmapped') {
                    $unmapped[] = $ref;

                    continue;
                }
                if ($resolution['status'] === 'ambiguous') {
                    $ambiguous[] = "{$ref} -> kandidat: ".$this->formatOptionCandidates($resolution['matches']);

                    continue;
                }

                $plans[$table][$platformId] = $resolution['app_id'];
            }
        }

        if ($unmapped !== [] || $ambiguous !== []) {
            $parts = [];
            if ($unmapped !== []) {
                $parts[] = 'Belum memiliki pasangan pada options(key=app): '.implode('; ', $unmapped);
            }
            if ($ambiguous !== []) {
                $parts[] = 'Pasangan options(key=app) bersifat ambigu: '.implode('; ', $ambiguous);
            }

            throw new RuntimeException('Rollback dihentikan: '.implode(' | ', $parts));
        }

        return $plans;
    }

    /**
     * @param  array<int, string>  $mapping
     */
    public function applyLegacyAppsToTable(string $table, array $mapping): void
    {
        foreach ($mapping as $platformId => $appId) {
            DB::table($table)
                ->where('platform_id', $platformId)
                ->whereNull('app')
                ->update(['app' => $appId]);
        }
    }

    /**
     * @return Collection<int, object>
     */
    private function loadPlatforms(): Collection
    {
        return Schema::hasTable('platforms')
            ? DB::table('platforms')->select(['id', 'slug', 'name'])->orderBy('id')->get()
            : collect();
    }

    /**
     * @return Collection<string, object>
     */
    private function loadAppOptions(): Collection
    {
        return Schema::hasTable('options')
            ? DB::table('options')->where('key', 'app')->select(['id', 'label', 'category'])->orderBy('sort')->orderBy('id')->get()->keyBy('id')
            : collect();
    }

    /**
     * Exact case-insensitive match takes precedence over alphanumeric normalization;
     * any collision across distinct platform IDs in the active tier is rejected as ambiguous.
     *
     * @param  Collection<int, object>  $platforms
     * @return array{status: 'matched', platform_id: int}|array{status: 'unmapped'}|array{status: 'ambiguous', matches: list<object>}
     */
    private function resolveAppToPlatform(string $appId, ?object $option, Collection $platforms): array
    {
        $candidates = $this->distinctNonEmpty($option !== null
            ? [$option->label, $option->category]
            : [$appId]);

        $exactMatches = $this->findMatchingPlatforms($candidates, $platforms, normalized: false);
        if ($exactMatches !== []) {
            if (count($exactMatches) > 1) {
                return ['status' => 'ambiguous', 'matches' => array_values($exactMatches)];
            }

            $only = reset($exactMatches);

            return ['status' => 'matched', 'platform_id' => (int) $only->id];
        }

        $normalizedMatches = $this->findMatchingPlatforms($candidates, $platforms, normalized: true);
        if ($normalizedMatches === []) {
            return ['status' => 'unmapped'];
        }
        if (count($normalizedMatches) > 1) {
            return ['status' => 'ambiguous', 'matches' => array_values($normalizedMatches)];
        }

        $only = reset($normalizedMatches);

        return ['status' => 'matched', 'platform_id' => (int) $only->id];
    }

    /**
     * @param  list<string>  $candidates
     * @param  Collection<int, object>  $platforms
     * @return array<int, object>
     */
    private function findMatchingPlatforms(array $candidates, Collection $platforms, bool $normalized): array
    {
        $matched = [];

        foreach ($candidates as $candidate) {
            $needle = $normalized ? $this->normalizeKey($candidate) : $this->exactKey($candidate);
            if ($needle === '') {
                continue;
            }

            foreach ($platforms as $platform) {
                foreach ([$platform->slug, $platform->name] as $fieldValue) {
                    $haystack = $normalized ? $this->normalizeKey((string) $fieldValue) : $this->exactKey((string) $fieldValue);
                    if ($haystack !== '' && $haystack === $needle) {
                        $matched[(int) $platform->id] = $platform;
                    }
                }
            }
        }

        return $matched;
    }

    /**
     * @param  Collection<int, object>  $options
     * @return array{status: 'matched', app_id: string}|array{status: 'unmapped'}|array{status: 'ambiguous', matches: list<object>}
     */
    private function resolvePlatformToApp(?object $platform, Collection $options): array
    {
        if ($platform === null) {
            return ['status' => 'unmapped'];
        }

        $candidates = $this->distinctNonEmpty([
            $platform->name,
            $platform->slug,
        ]);

        $exactMatches = $this->findMatchingOptions($candidates, $options, normalized: false);
        if ($exactMatches !== []) {
            if (count($exactMatches) > 1) {
                return ['status' => 'ambiguous', 'matches' => array_values($exactMatches)];
            }

            $only = reset($exactMatches);

            return ['status' => 'matched', 'app_id' => (string) $only->id];
        }

        $normalizedMatches = $this->findMatchingOptions($candidates, $options, normalized: true);
        if ($normalizedMatches === []) {
            return ['status' => 'unmapped'];
        }
        if (count($normalizedMatches) > 1) {
            return ['status' => 'ambiguous', 'matches' => array_values($normalizedMatches)];
        }

        $only = reset($normalizedMatches);

        return ['status' => 'matched', 'app_id' => (string) $only->id];
    }

    /**
     * @param  list<string>  $candidates
     * @param  Collection<int, object>  $options
     * @return array<string, object>
     */
    private function findMatchingOptions(array $candidates, Collection $options, bool $normalized): array
    {
        $matched = [];

        foreach ($candidates as $candidate) {
            $needle = $normalized ? $this->normalizeKey($candidate) : $this->exactKey($candidate);
            if ($needle === '') {
                continue;
            }

            foreach ($options as $option) {
                foreach ([$option->label, $option->category] as $fieldValue) {
                    $haystack = $normalized ? $this->normalizeKey((string) $fieldValue) : $this->exactKey((string) $fieldValue);
                    if ($haystack !== '' && $haystack === $needle) {
                        $matched[(string) $option->id] = $option;
                    }
                }
            }
        }

        return $matched;
    }

    /**
     * @param  list<mixed>  $values
     * @return list<string>
     */
    private function distinctNonEmpty(array $values): array
    {
        $seen = [];
        $result = [];

        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }
            $trimmed = trim($value);
            if ($trimmed === '' || array_key_exists($trimmed, $seen)) {
                continue;
            }
            $seen[$trimmed] = true;
            $result[] = $trimmed;
        }

        return $result;
    }

    private function exactKey(string $value): string
    {
        return mb_strtolower(trim($value), 'UTF-8');
    }

    private function normalizeKey(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $value));
    }

    /**
     * @param  list<object>  $platforms
     */
    private function formatPlatformCandidates(array $platforms): string
    {
        return implode(', ', array_map(
            fn (object $p): string => "#{$p->id} [slug={$p->slug}, name={$p->name}]",
            $platforms,
        ));
    }

    /**
     * @param  list<object>  $options
     */
    private function formatOptionCandidates(array $options): string
    {
        return implode(', ', array_map(
            fn (object $o): string => "{$o->id} [label={$o->label}]",
            $options,
        ));
    }

    /**
     * @param  list<string>  $unmapped
     * @param  list<string>  $ambiguous
     */
    private function throwIfProblems(array $unmapped, array $ambiguous, string $target): void
    {
        if ($unmapped === [] && $ambiguous === []) {
            return;
        }

        $sections = [];
        if ($unmapped !== []) {
            $sections[] = 'Data berikut belum memiliki pasangan pada Master Platform (platforms): '.implode('; ', $unmapped);
        }
        if ($ambiguous !== []) {
            $sections[] = 'Pasangan Master Platform (platforms) bersifat ambigu karena benturan nama/slug: '.implode('; ', $ambiguous);
        }

        throw new RuntimeException(
            implode(' | ', $sections).". Perbaiki referensi atau data Master Platform sebelum mengganti kolom app ke {$target}.",
        );
    }
}
