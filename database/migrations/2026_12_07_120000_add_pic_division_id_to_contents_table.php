<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents') && ! Schema::hasColumn('contents', 'pic_division_id')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->foreignId('pic_division_id')
                    ->nullable()
                    ->after('pic_account_id')
                    ->constrained('divisions')
                    ->restrictOnDelete();

                $table->index(['pic_division_id', 'archived'], 'contents_pic_division_archived_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'pic_division_id')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->dropForeign(['pic_division_id']);
                $table->dropIndex('contents_pic_division_archived_index');
                $table->dropColumn('pic_division_id');
            });
        }
    }
};
