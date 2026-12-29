<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Set when someone takes a Done task out of the archive by hand. Auto archive skips such a task while it stays
     * Done, so the next daily run does not archive it again because of its old completed_at. Reopening clears it,
     * so the rule applies again from the next completion.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->timestamp('unarchived_at')->nullable()->after('archived_by');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('unarchived_at');
        });
    }
};
