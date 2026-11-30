<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markaz_sync_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('dataset', 30);
            $table->date('date_from');
            $table->date('date_to');
            $table->dateTime('cycle_at');
            $table->string('status', 30)->default('queued');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['platform_id', 'status']);
        });
        Schema::create('markaz_sync_request_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('markaz_sync_requests')->restrictOnDelete();
            $table->string('dataset', 30);
            $table->date('date_from');
            $table->date('date_to');
            $table->string('status', 30)->default('queued');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['request_id', 'dataset', 'date_from', 'date_to'], 'markaz_request_unit_unique');
            $table->index(['status', 'dispatched_at']);
        });
        Schema::table('sync_logs', function (Blueprint $table) {
            $table->foreignId('request_unit_id')->nullable()->constrained('markaz_sync_request_units')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sync_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('request_unit_id'));
        Schema::dropIfExists('markaz_sync_request_units');
        Schema::dropIfExists('markaz_sync_requests');
    }
};
