<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Funnel;

/**
 * Every logged-in account may read funnels; only active Admin, Manager, Supervisor, and Employee accounts may manage them.
 */
class FunnelPolicy
{
    public function viewAny(Account $user): bool
    {
        return true;
    }

    public function view(Account $user, Funnel $funnel): bool
    {
        return true;
    }

    public function create(Account $user): bool
    {
        return $user->canManagePromo();
    }

    public function update(Account $user, Funnel $funnel): bool
    {
        return $user->canManagePromo();
    }

    public function delete(Account $user, Funnel $funnel): bool
    {
        return $user->canManagePromo();
    }
}
