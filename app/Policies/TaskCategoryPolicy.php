<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Permission;
use App\Models\TaskCategory;

/**
 * Admin and Managers maintain the category master. "Lainnya" and deactivating a category that tasks use are
 * reserved for an Admin. A used category is never deleted, only deactivated.
 */
class TaskCategoryPolicy
{
    public function viewAny(Account $user): bool
    {
        return $user->is_active && $user->hasPermission(Permission::TASK_CATEGORY_MANAGE);
    }

    public function view(Account $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(Account $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Also covers activating.
     */
    public function update(Account $user, TaskCategory $category): bool
    {
        return $this->viewAny($user) && ($user->isAdmin() || ! $category->isOther());
    }

    public function deactivate(Account $user, TaskCategory $category): bool
    {
        return $this->update($user, $category) && ($user->isAdmin() || ! $category->isUsed());
    }

    public function delete(Account $user, TaskCategory $category): bool
    {
        return $this->update($user, $category) && ! $category->isUsed();
    }
}
