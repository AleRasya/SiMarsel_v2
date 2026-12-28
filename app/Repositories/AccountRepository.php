<?php

namespace App\Repositories;

use App\Models\Account;
use App\Models\Role;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AccountRepository
{
    /**
     * Columns that tie an account to task history. Soft-deleted rows count too, since they are still history.
     *
     * @var array<string, array<int, string>>
     */
    private const TASK_HISTORY_REFERENCES = [
        'tasks' => ['creator_id', 'deleted_by'],
        'task_assignments' => ['account_id', 'assigned_by', 'unassigned_by'],
        'task_activities' => ['account_id'],
        'task_evidences' => ['submitter_id', 'deleted_by'],
        'task_reviews' => ['reviewer_id'],
        'task_comments' => ['author_id'],
        'task_divisions' => ['added_by'],
        'calendar_events' => ['creator_id'],
    ];

    /**
     * Columns that tie an account to Create Konten data (enforced with ON DELETE RESTRICT).
     *
     * @var array<string, array<int, string>>
     */
    private const CREATE_KONTEN_REFERENCES = [
        'contents' => ['marketing_user_id', 'pic_account_id', 'published_by'],
        'events' => ['user_id'],
        'footage' => ['uploaded_by'],
        'kpis' => ['user_id'],
        'user_apps' => ['user_id'],
    ];

    public function hasTaskHistory(Account $account): bool
    {
        return $this->hasReferences($account, self::TASK_HISTORY_REFERENCES);
    }

    public function hasCreateKontenReferences(Account $account): bool
    {
        return $this->hasReferences($account, self::CREATE_KONTEN_REFERENCES);
    }

    /**
     * @param  array<string, array<int, string>>  $references
     */
    private function hasReferences(Account $account, array $references): bool
    {
        foreach ($references as $table => $columns) {
            $referenced = DB::table($table)
                ->where(function ($query) use ($columns, $account) {
                    foreach ($columns as $column) {
                        $query->orWhere($column, $account->id);
                    }
                })
                ->exists();

            if ($referenced) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Collection<int, Account>
     */
    public function all(): Collection
    {
        return Account::with(['role', 'division'])->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Account
    {
        return Account::create($data)->load(['role', 'division']);
    }

    /**
     * Lock the Admin role row to serialize operations that may remove an active Admin.
     */
    public function lockAdminRole(): ?Role
    {
        return Role::query()->where('code_role', Role::ADMIN)->lockForUpdate()->first();
    }

    public function hasOtherActiveAdmin(Account $account, int $adminRoleId): bool
    {
        return Account::query()
            ->where('role_id', $adminRoleId)
            ->where('is_active', true)
            ->whereKeyNot($account->id)
            ->lockForUpdate()
            ->exists();
    }

    /**
     * The account as it is now in the database, locked until the surrounding transaction ends.
     */
    public function lockForUpdate(Account $account): Account
    {
        return Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Account $account, array $data): Account
    {
        $account->update($data);

        return $account->load(['role', 'division']);
    }

    public function delete(Account $account): void
    {
        $account->notifications()->delete();
        $account->delete();
    }

    /**
     * End database sessions belonging to the account, optionally keeping one active session id.
     */
    public function deleteSessions(Account $account, ?string $exceptSessionId = null): void
    {
        // shortcut: only the database session driver stores user_id; revisit if SESSION_DRIVER changes.
        DB::table(config('session.table'))
            ->where('user_id', $account->id)
            ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
