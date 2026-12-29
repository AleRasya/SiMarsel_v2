<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The category master is maintained by Admin and Managers only. Safe to run more than once and safe when the
     * role or permission does not exist.
     */
    public function up(): void
    {
        $roleId = DB::table('roles')->where('code_role', 'SPV')->value('id');
        $permissionId = DB::table('permissions')->where('code', 'task_category.manage')->value('id');

        if ($roleId === null || $permissionId === null) {
            return;
        }

        DB::table('role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->delete();
    }

    /**
     * Not reverted, so a rollback never widens access automatically.
     */
    public function down(): void {}
};
