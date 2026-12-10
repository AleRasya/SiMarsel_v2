<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->backfillScriptReadyAt();

        if (Schema::hasTable('contents')) {
            Schema::table('contents', function (Blueprint $table) {
                foreach (['script_status', 'qc_status'] as $column) {
                    if (Schema::hasColumn('contents', $column)) {
                        $table->dropForeign([$column]);
                    }
                }
            });

            Schema::table('contents', function (Blueprint $table) {
                $columns = array_values(array_filter(
                    ['script_status', 'qc_status', 'qc_at'],
                    fn (string $column): bool => Schema::hasColumn('contents', $column),
                ));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('options')) {
            DB::table('options')->whereIn('key', ['script', 'qc'])->delete();

            DB::table('options')
                ->where('key', 'creative')
                ->where('semantic', 'Shooting')
                ->update(['label' => 'Execution', 'semantic' => 'Execution', 'category' => 'Execution']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('options')) {
            DB::table('options')
                ->where('key', 'creative')
                ->where('semantic', 'Execution')
                ->update(['label' => 'Shooting', 'semantic' => 'Shooting', 'category' => 'Shooting']);

            $now = now();
            DB::table('options')->insertOrIgnore([
                ['id' => 'script:1', 'key' => 'script', 'label' => 'Draft', 'semantic' => 'Draft', 'sort' => 0, 'archived' => false, 'category' => 'Draft', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 'script:2', 'key' => 'script', 'label' => 'Skrip ready', 'semantic' => 'Ready', 'sort' => 1, 'archived' => false, 'category' => 'Skrip ready', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 'qc:1', 'key' => 'qc', 'label' => 'Belum QC', 'semantic' => '', 'sort' => 0, 'archived' => false, 'category' => 'Belum QC', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 'qc:2', 'key' => 'qc', 'label' => 'Done', 'semantic' => 'Done', 'sort' => 1, 'archived' => false, 'category' => 'Done', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 'qc:3', 'key' => 'qc', 'label' => 'Revisi', 'semantic' => 'Revisi', 'sort' => 2, 'archived' => false, 'category' => 'Revisi', 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        if (Schema::hasTable('contents')) {
            Schema::table('contents', function (Blueprint $table) {
                if (! Schema::hasColumn('contents', 'script_status')) {
                    $table->string('script_status', 64)->default('script:1')->after('production_start_date');
                }
                if (! Schema::hasColumn('contents', 'qc_status')) {
                    $table->string('qc_status', 64)->default('qc:1')->after('creative_status');
                }
                if (! Schema::hasColumn('contents', 'qc_at')) {
                    $table->dateTime('qc_at')->nullable()->after('link_at');
                }
            });

            Schema::table('contents', function (Blueprint $table) {
                $table->foreign('script_status')->references('id')->on('options')->restrictOnDelete();
                $table->foreign('qc_status')->references('id')->on('options')->restrictOnDelete();
            });
        }
    }

    /**
     * script_ready_at used to follow script_status; it now follows Status Produksi leaving the Script stage.
     * Contents already past Script without a timestamp get the time of their first Status Produksi change
     * away from Script when the events history has it.
     */
    private function backfillScriptReadyAt(): void
    {
        if (! Schema::hasTable('contents') || ! Schema::hasTable('events') || ! Schema::hasTable('options')) {
            return;
        }

        $scriptIds = DB::table('options')->where('key', 'creative')->where('semantic', 'Script')->pluck('id')->all();

        if ($scriptIds === []) {
            return;
        }

        DB::table('contents')
            ->whereNull('script_ready_at')
            ->whereNotIn('creative_status', $scriptIds)
            ->orderBy('id')
            ->each(function (object $content) use ($scriptIds): void {
                $firstLeft = DB::table('events')
                    ->where('content_id', $content->id)
                    ->where('field', 'creative_status')
                    ->whereIn('from_value', $scriptIds)
                    ->whereNotIn('to_value', $scriptIds)
                    ->min('at');

                if ($firstLeft !== null) {
                    DB::table('contents')->where('id', $content->id)->update(['script_ready_at' => $firstLeft]);
                }
            });
    }
};
