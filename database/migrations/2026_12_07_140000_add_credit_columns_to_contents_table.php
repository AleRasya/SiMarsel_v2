<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents')) {
            Schema::table('contents', function (Blueprint $table) {
                if (! Schema::hasColumn('contents', 'credited_account_id')) {
                    $table->foreignId('credited_account_id')
                        ->nullable()
                        ->after('pic_division_id')
                        ->constrained('accounts')
                        ->restrictOnDelete();
                }

                if (! Schema::hasColumn('contents', 'credited_division_id')) {
                    $table->foreignId('credited_division_id')
                        ->nullable()
                        ->after('credited_account_id')
                        ->constrained('divisions')
                        ->restrictOnDelete();
                }

                $table->index(['credited_account_id', 'credited_division_id'], 'contents_credited_account_division_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contents')) {
            Schema::table('contents', function (Blueprint $table) {
                if (Schema::hasColumn('contents', 'credited_division_id')) {
                    $table->dropForeign(['credited_division_id']);
                }

                if (Schema::hasColumn('contents', 'credited_account_id')) {
                    $table->dropForeign(['credited_account_id']);
                }

                if (Schema::hasColumn('contents', 'credited_account_id') && Schema::hasColumn('contents', 'credited_division_id')) {
                    $table->dropIndex('contents_credited_account_division_index');
                    $table->dropColumn(['credited_division_id', 'credited_account_id']);
                }
            });
        }
    }
};
