<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            // The account proposed as PIC; null for a forward.
            $table->foreignId('account_id')->nullable()->constrained('accounts')->cascadeOnDelete();
            // Destination: the division forwarded to, or the proposed PIC's division.
            $table->foreignId('division_id')->nullable()->constrained()->nullOnDelete();
            // The task's owner when the request was filed; a request is void once the task has moved.
            $table->foreignId('from_division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['task_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_requests');
    }
};
