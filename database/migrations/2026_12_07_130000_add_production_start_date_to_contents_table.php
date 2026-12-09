<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents') && ! Schema::hasColumn('contents', 'production_start_date')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->date('production_start_date')->nullable()->after('upload_date');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'production_start_date')) {
            Schema::table('contents', function (Blueprint $table) {
                $table->dropColumn('production_start_date');
            });
        }
    }
};
