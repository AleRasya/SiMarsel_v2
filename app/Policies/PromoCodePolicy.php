<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\PromoCode;

/**
 * Every logged-in account may read promo codes; only active Admin, Manager, Supervisor, and Employee accounts may manage them.
 */
class PromoCodePolicy
{
    public function viewAny(Account $user): bool
    {
        return true;
    }

    public function view(Account $user, PromoCode $promoCode): bool
    {
        return true;
    }

    public function create(Account $user): bool
    {
        return $user->canManagePromo();
    }

    public function update(Account $user, PromoCode $promoCode): bool
    {
        return $user->canManagePromo();
    }

    public function delete(Account $user, PromoCode $promoCode): bool
    {
        return $user->canManagePromo();
    }
}
