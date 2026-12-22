<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The status stays failed or partial; this marks that the request ended by passing the time limit.
        Schema::table('markaz_sync_requests', function (Blueprint $table) {
            $table->timestamp('expired_at')->nullable()->after('finished_at');
        });
    }

    public function down(): void
    {
        Schema::table('markaz_sync_requests', fn (Blueprint $table) => $table->dropColumn('expired_at'));
    }
};
