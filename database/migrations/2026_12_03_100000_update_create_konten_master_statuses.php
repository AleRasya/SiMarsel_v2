<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<string, list<array{id: string, label: string, semantic: string, sort: int}>>
     */
    private const NEW_OPTIONS = [
        'creative' => [
            ['id' => 'creative:1', 'label' => 'Script', 'semantic' => 'Script', 'sort' => 0],
            ['id' => 'creative:2', 'label' => 'Shooting', 'semantic' => 'Shooting', 'sort' => 1],
            ['id' => 'creative:3', 'label' => 'Editing', 'semantic' => 'Editing', 'sort' => 2],
            ['id' => 'creative:4', 'label' => 'QC', 'semantic' => 'QC', 'sort' => 3],
            ['id' => 'creative:5', 'label' => 'Revision', 'semantic' => 'Revision', 'sort' => 4],
            ['id' => 'creative:6', 'label' => 'Ready', 'semantic' => 'Ready', 'sort' => 5],
            ['id' => 'creative:7', 'label' => 'Posted', 'semantic' => 'Posted', 'sort' => 6],
        ],
        'talent' => [
            ['id' => 'talent:1', 'label' => 'Menunggu', 'semantic' => 'Menunggu', 'sort' => 0],
            ['id' => 'talent:2', 'label' => 'Dijadwalkan', 'semantic' => 'Dijadwalkan', 'sort' => 1],
            ['id' => 'talent:3', 'label' => 'Berjalan', 'semantic' => 'Berjalan', 'sort' => 2],
            ['id' => 'talent:4', 'label' => 'Selesai', 'semantic' => 'Selesai', 'sort' => 3],
            ['id' => 'talent:5', 'label' => 'Tidak Diperlukan', 'semantic' => 'Tidak Diperlukan', 'sort' => 4],
        ],
    ];

    /**
     * @var array<string, list<array{id: string, label: string, semantic: string, sort: int}>>
     */
    private const LEGACY_OPTIONS = [
        'creative' => [
            ['id' => 'creative:1', 'label' => 'Belum diedit', 'semantic' => 'Belum', 'sort' => 0],
            ['id' => 'creative:2', 'label' => 'Done', 'semantic' => 'Done', 'sort' => 1],
        ],
        'talent' => [
            ['id' => 'talent:1', 'label' => 'Belum take', 'semantic' => 'Belum', 'sort' => 0],
            ['id' => 'talent:2', 'label' => 'Done', 'semantic' => 'Done', 'sort' => 1],
            ['id' => 'talent:3', 'label' => 'Tidak perlu', 'semantic' => 'Tidak perlu', 'sort' => 2],
        ],
    ];

    public function up(): void
    {
        $now = now();

        DB::transaction(function () use ($now): void {
            // Detect legacy option labels before updating so re-running is safe and never remaps new statuses.
            $hasLegacyCreativeDone = DB::table('options')
                ->where('id', 'creative:2')
                ->where(function ($query): void {
                    $query->where('label', 'Done')->orWhere('semantic', 'Done');
                })
                ->exists();

            $hasLegacyTalentDone = DB::table('options')
                ->where('id', 'talent:2')
                ->where(function ($query): void {
                    $query->where('label', 'Done')->orWhere('semantic', 'Done');
                })
                ->exists();

            $hasLegacyTalentNotNeeded = DB::table('options')
                ->where('id', 'talent:3')
                ->where(function ($query): void {
                    $query->where('label', 'Tidak perlu')->orWhere('semantic', 'Tidak perlu');
                })
                ->exists();

            // Insert target option rows first so FK ON DELETE RESTRICT allows remapping contents safely.
            $insertRows = [];
            foreach (self::NEW_OPTIONS as $key => $items) {
                foreach ($items as $item) {
                    $insertRows[] = [
                        'id' => $item['id'],
                        'key' => $key,
                        'label' => $item['label'],
                        'semantic' => $item['semantic'],
                        'sort' => $item['sort'],
                        'archived' => false,
                        'category' => $item['label'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            DB::table('options')->insertOrIgnore($insertRows);

            if ($hasLegacyCreativeDone) {
                DB::table('contents')
                    ->where('creative_status', 'creative:2')
                    ->update(['creative_status' => 'creative:6']);
            }

            if ($hasLegacyTalentDone) {
                DB::table('contents')
                    ->where('talent_status', 'talent:2')
                    ->update(['talent_status' => 'talent:4']);
            }

            if ($hasLegacyTalentNotNeeded) {
                DB::table('contents')
                    ->where('talent_status', 'talent:3')
                    ->update(['talent_status' => null]);
            }

            foreach (self::NEW_OPTIONS as $key => $items) {
                foreach ($items as $item) {
                    DB::table('options')
                        ->where('id', $item['id'])
                        ->update([
                            'key' => $key,
                            'label' => $item['label'],
                            'semantic' => $item['semantic'],
                            'sort' => $item['sort'],
                            'archived' => false,
                            'category' => $item['label'],
                            'updated_at' => $now,
                        ]);
                }
            }
        });
    }

    public function down(): void
    {
        $now = now();

        DB::transaction(function () use ($now): void {
            DB::table('contents')
                ->whereIn('creative_status', ['creative:2', 'creative:3', 'creative:4', 'creative:5'])
                ->update(['creative_status' => 'creative:1']);

            DB::table('contents')
                ->whereIn('creative_status', ['creative:6', 'creative:7'])
                ->update(['creative_status' => 'creative:2']);

            DB::table('contents')
                ->whereIn('talent_status', ['talent:2', 'talent:3'])
                ->update(['talent_status' => 'talent:1']);

            DB::table('contents')
                ->where('talent_status', 'talent:4')
                ->update(['talent_status' => 'talent:2']);

            DB::table('contents')
                ->where('talent_status', 'talent:5')
                ->update(['talent_status' => 'talent:3']);

            foreach (self::LEGACY_OPTIONS as $key => $items) {
                foreach ($items as $item) {
                    DB::table('options')
                        ->where('id', $item['id'])
                        ->update([
                            'key' => $key,
                            'label' => $item['label'],
                            'semantic' => $item['semantic'],
                            'sort' => $item['sort'],
                            'archived' => false,
                            'category' => $item['label'],
                            'updated_at' => $now,
                        ]);
                }
            }

            DB::table('options')
                ->whereIn('id', ['creative:3', 'creative:4', 'creative:5', 'creative:6', 'creative:7', 'talent:4', 'talent:5'])
                ->delete();
        });
    }
};
