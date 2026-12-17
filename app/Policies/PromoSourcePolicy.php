<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\PromoSource;

/**
 * Every logged-in account may read promo sources; only active Admin, Manager, Supervisor, and Employee accounts may manage them.
 */
class PromoSourcePolicy
{
    public function viewAny(Account $user): bool
    {
        return true;
    }

    public function view(Account $user, PromoSource $promoSource): bool
    {
        return true;
    }

    public function create(Account $user): bool
    {
        return $user->canManagePromo();
    }

    public function update(Account $user, PromoSource $promoSource): bool
    {
        return $user->canManagePromo();
    }

    public function delete(Account $user, PromoSource $promoSource): bool
    {
        return $user->canManagePromo();
    }
}
