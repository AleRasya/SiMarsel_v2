<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Revoke task.view_all from the Freelance role so Freelance accounts only see tasks where they are an active PIC.
     * Safe to run more than once and safe when the role or permission does not exist.
     */
    public function up(): void
    {
        $freelanceRoleId = DB::table('roles')->where('code_role', 'FRL')->value('id');
        $viewAllPermissionId = DB::table('permissions')->where('code', 'task.view_all')->value('id');

        if ($freelanceRoleId === null || $viewAllPermissionId === null) {
            return;
        }

        DB::table('role_permissions')
            ->where('role_id', $freelanceRoleId)
            ->where('permission_id', $viewAllPermissionId)
            ->delete();
    }

    /**
     * Data migration is intentionally not reverted so Freelance visibility is never widened automatically.
     */
    public function down(): void {}
};
