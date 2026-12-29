<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A Done task can be archived: it leaves the Board and the active lists but keeps everything it has, and can be
     * brought back. archived_by stays empty when the system archived it automatically.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('completed_at');
            $table->foreignId('archived_by')->nullable()->after('archived_at')->constrained('accounts')->nullOnDelete();
            $table->index(['archived_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['archived_at', 'status']);
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn('archived_at');
        });
    }
};
