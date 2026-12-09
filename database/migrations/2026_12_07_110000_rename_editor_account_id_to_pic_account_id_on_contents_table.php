<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'editor_account_id')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->renameColumn('editor_account_id', 'pic_account_id');
            });
        }

        if (Schema::hasTable('events')) {
            DB::table('events')
                ->where('field', 'editor_account_id')
                ->update(['field' => 'pic_account_id']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('events')) {
            DB::table('events')
                ->where('field', 'pic_account_id')
                ->update(['field' => 'editor_account_id']);
        }

        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'pic_account_id')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->renameColumn('pic_account_id', 'editor_account_id');
            });
        }
    }
};
