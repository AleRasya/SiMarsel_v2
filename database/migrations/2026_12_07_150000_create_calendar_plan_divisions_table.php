<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_plan_divisions', function (Blueprint $table) {
            $table->id();
            $table->string('app', 64);
            $table->string('type', 20);
            $table->date('date');
            $table->foreignId('division_id')->constrained('divisions')->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamps();

            $table->unique(['app', 'type', 'date', 'division_id'], 'calendar_plan_divisions_slot_division_unique');
            $table->index(['date', 'division_id'], 'calendar_plan_divisions_date_division_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_plan_divisions');
    }
};
