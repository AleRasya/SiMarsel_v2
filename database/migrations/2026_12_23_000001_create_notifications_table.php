<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 80);
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->string('dedupe_key', 120)->nullable();
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'idx_notif_recipient_unread');
            $table->index(['notifiable_type', 'notifiable_id', 'created_at', 'id'], 'idx_notif_recipient_created');
            $table->unique(['notifiable_type', 'notifiable_id', 'dedupe_key'], 'uq_notif_recipient_dedupe');
            $table->index(['read_at', 'created_at'], 'idx_notif_prune');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
