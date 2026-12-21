<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Role;

class AccountPolicy
{
    /**
     * Every logged-in role can view the account list.
     */
    public function viewAny(Account $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can register new accounts.
     */
    public function create(Account $user): bool
    {
        return $user->isAdmin() || $user->isManager();
    }

    /**
     * Determine whether the user can assign the given role id.
     */
    public function assignRole(Account $user, int $roleId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isManager()) {
            return false;
        }

        $adminRoleId = Role::where('code_role', Role::ADMIN)->value('id');

        return $adminRoleId === null || $roleId !== (int) $adminRoleId;
    }

    /**
     * Determine whether the user can update the account.
     */
    public function update(Account $user, Account $account): bool
    {
        return $user->isAdmin() || ($user->isManager() && ! $account->isAdmin());
    }

    /**
     * Determine whether the user can delete the account.
     */
    public function delete(Account $user, Account $account): bool
    {
        return $user->isAdmin() || ($user->isManager() && ! $account->isAdmin());
    }
}
