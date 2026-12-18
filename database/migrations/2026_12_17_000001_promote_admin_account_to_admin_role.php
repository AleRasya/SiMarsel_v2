<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        'task.view_all' => 'Melihat daftar dan detail tugas seluruh divisi.',
        'task.create' => 'Membuat tugas.',
        'task.update' => 'Mengubah informasi tugas.',
        'task.delete' => 'Menghapus tugas.',
        'task.assign' => 'Menetapkan dan melepas PIC tugas.',
        'task.review' => 'Memberi keputusan review (Approve atau Request Revision).',
        'task.change_status' => 'Mengubah status tugas.',
    ];

    /**
     * Ensure the Admin role and its permissions exist, then promote the default `admin` account to Admin.
     * Safe to run more than once and safe when the `admin` account does not exist.
     */
    public function up(): void
    {
        $now = now();

        $adminRoleId = DB::table('roles')->where('code_role', 'ADM')->value('id');
        if ($adminRoleId === null) {
            $adminRoleId = DB::table('roles')->insertGetId([
                'code_role' => 'ADM',
                'name' => 'Admin',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::PERMISSIONS as $code => $description) {
            DB::table('permissions')->insertOrIgnore([
                'code' => $code,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissionIds = DB::table('permissions')->pluck('id');
        foreach ($permissionIds as $permissionId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $adminRoleId,
                'permission_id' => $permissionId,
            ]);
        }

        $adminAccount = DB::table('accounts')->where('username', 'admin')->first();
        if ($adminAccount === null || (int) $adminAccount->role_id === (int) $adminRoleId) {
            return;
        }

        DB::transaction(function () use ($adminAccount, $adminRoleId, $now): void {
            DB::table('accounts')
                ->where('id', $adminAccount->id)
                ->update([
                    'role_id' => $adminRoleId,
                    'updated_at' => $now,
                ]);

            DB::table('account_role_changes')->insert([
                'account_id' => $adminAccount->id,
                'account_fullname' => $adminAccount->fullname,
                'account_username' => $adminAccount->username,
                'old_role_id' => $adminAccount->role_id,
                'new_role_id' => $adminRoleId,
                'changed_by' => null,
                'changed_by_fullname' => 'Sistem (migrasi)',
                'changed_by_username' => null,
                'changed_at' => $now,
            ]);
        });
    }

    /**
     * Data migration is intentionally not reverted so an active Admin is never demoted automatically.
     */
    public function down(): void {}
};
