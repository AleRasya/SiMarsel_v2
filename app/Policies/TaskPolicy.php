<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Division;
use App\Models\Permission;
use App\Models\Task;

class TaskPolicy
{
    /**
     * Every active account can open the task list; its rows are scoped by Task::scopeVisibleTo().
     */
    public function viewAny(Account $user): bool
    {
        return $user->is_active;
    }

    /**
     * Every active account sees the summary of every task. Seeing grants no change.
     */
    public function view(Account $user): bool
    {
        return $user->is_active;
    }

    /**
     * Detail, comments, history, reviews, and evidence: not for a Freelance who is not an active PIC.
     */
    public function viewDetail(Account $user, Task $task): bool
    {
        return $task->detailVisibleTo($user);
    }

    /**
     * Admin and Managers create tasks for every division, a Supervisor for the division they manage; Staff and
     * Freelance cannot create tasks. Which division is checked by StoreTaskRequest.
     */
    public function create(Account $user): bool
    {
        return $user->is_active
            && $user->hasPermission(Permission::TASK_CREATE)
            && Division::query()->taskCreatableBy($user)->exists();
    }

    /**
     * Admin, Managers, and the division's Supervisor may edit the task; its active PICs may only update its status.
     */
    public function update(Account $user, Task $task): bool
    {
        return $task->updatableBy($user);
    }

    /**
     * Admin and Managers may delete tasks of every division, a Supervisor tasks of their own division; Staff and
     * Freelance never, not even as its PIC. A Done task may be deleted too, with a reason (DeleteTaskRequest).
     */
    public function delete(Account $user, Task $task): bool
    {
        return $task->managedBy($user, Permission::TASK_DELETE);
    }

    /**
     * Admin and Managers may reopen a Done task of every division, a Supervisor one of their own division; Staff and
     * Freelance never, not even as its PIC. Whether the task is Done is checked by TaskService so the rejection
     * carries its reason.
     */
    public function reopen(Account $user, Task $task): bool
    {
        return $task->managedBy($user, Permission::TASK_UPDATE);
    }

    /**
     * Same people as reopen(): archive and unarchive are post-completion management. Whether the task is Done, and
     * whether it is archived already, is checked by TaskService so the rejection carries its reason.
     */
    public function archive(Account $user, Task $task): bool
    {
        return $task->managedBy($user, Permission::TASK_UPDATE);
    }

    /**
     * Admin and Managers may add or release PICs and forward tasks of every division, a Supervisor tasks of their
     * own division; Staff and Freelance never.
     */
    public function assign(Account $user, Task $task): bool
    {
        return $task->assignableBy($user);
    }

    /**
     * Filing a cross-division PIC or forward request is for whoever manages the task but may not do it directly,
     * that is the Supervisor of its division. Admin and Managers assign and forward right away.
     */
    public function requestDivision(Account $user, Task $task): bool
    {
        return $task->assignableBy($user) && ! $user->assignsPicsAcrossDivisions();
    }

    /**
     * Only accounts that take part in the workflow may request a status change: an active PIC, or an account that
     * manages the task. Seeing the task is not enough (403). Whether this account may make this particular move
     * (PIC vs. Admin/Manager/Supervisor) is checked by TaskService so the rejection carries its reason (422).
     */
    public function changeStatus(Account $user, Task $task): bool
    {
        return $user->hasPermission(Permission::TASK_CHANGE_STATUS)
            && ($task->assignedTo($user) || $task->managedBy($user));
    }

    /**
     * Admin and Managers for every division, and the Supervisor of the task's division, may approve a task that
     * requires review or request its revision; Staff and Freelance only see the result. Whether the task is in On
     * Review, and whether this reviewer may approve it, is checked by TaskReviewService so the rejection carries its
     * reason.
     */
    public function review(Account $user, Task $task): bool
    {
        return $task->reviewableBy($user);
    }

    /**
     * Only the task's active PICs send evidence for it; everyone else sees it through view(). Whether the task's
     * status still accepts evidence is checked by TaskEvidenceService so the rejection carries its reason.
     */
    public function submitEvidence(Account $user, Task $task): bool
    {
        return $task->assignedTo($user);
    }

    /**
     * Admin and Managers for every division, the Supervisor of the task's division, and its active PICs may comment;
     * everyone else reads the discussion through view(). Whether the task is Done is checked by TaskCommentService so
     * the rejection carries its reason.
     */
    public function comment(Account $user, Task $task): bool
    {
        return $task->commentableBy($user);
    }

    /**
     * An active PIC withdraws their own evidence; whoever manages the task may withdraw anyone's with a reason.
     * Which evidence, the reason, and the task's status are checked by TaskEvidenceService.
     */
    public function deleteEvidence(Account $user, Task $task): bool
    {
        return $user->hasPermission(Permission::TASK_UPDATE)
            && ($task->assignedTo($user) || $task->managedBy($user));
    }
}
