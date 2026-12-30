<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\HasDatabaseNotifications;
use Illuminate\Support\Facades\DB;

#[Fillable(['role_id', 'division_id', 'fullname', 'username', 'password', 'is_active'])]
#[Hidden(['password'])]
class Account extends Authenticatable
{
    use HasDatabaseNotifications;

    public const USERNAME_FORMAT = '/^[a-zA-Z0-9._]{4,25}$/';

    /**
     * The accounts table has no remember_token column.
     */
    protected $rememberTokenName = '';

    /**
     * Same default as the column, so a new account is active before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Deactivating an account ends its sessions on every device, so reactivating it requires a new login.
     * EnsureAccountIsActive still catches sessions of accounts deactivated outside Eloquent.
     */
    protected static function booted(): void
    {
        // shortcut: only the database session driver stores user_id; revisit if SESSION_DRIVER changes.
        static::updated(function (Account $account) {
            if ($account->wasChanged('is_active') && ! $account->is_active) {
                DB::table(config('session.table'))->where('user_id', $account->id)->delete();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * Every PIC assignment of the account, active and released.
     */
    public function taskAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    /**
     * Tasks the account is an active PIC of.
     */
    public function assignedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_assignments')
            ->wherePivotNull('unassigned_at')
            ->withPivot(['id', 'assigned_by', 'assigned_at']);
    }

    /**
     * Role audit, oldest first.
     */
    public function roleChanges(): HasMany
    {
        return $this->hasMany(AccountRoleChange::class)->orderBy('changed_at')->orderBy('id');
    }

    public function taskComments(): HasMany
    {
        return $this->hasMany(TaskComment::class, 'author_id');
    }

    /**
     * Accounts that can be PIC of a task: active Staff, Freelance, and Supervisors of any division, so a task can
     * be assigned across divisions.
     */
    public function scopeAssignableAsPic(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('role', fn (Builder $query) => $query->whereIn('code_role', Role::PIC_ROLES));
    }

    /**
     * Accounts the assigner may add as a new PIC: Admin and Managers from every division, a Supervisor only from the
     * division they manage. Anyone else may not assign PICs.
     */
    public function scopeAssignableAsPicBy(Builder $query, Account $assigner): void
    {
        $query->assignableAsPic();

        if (! $assigner->assignsPicsAcrossDivisions()) {
            $query->where('division_id', $assigner->isSupervisor() ? ($assigner->division_id ?? 0) : 0);
        }
    }

    /**
     * Admin and Managers work across divisions: they assign PICs from, and move tasks to, every division.
     */
    public function assignsPicsAcrossDivisions(): bool
    {
        return $this->isAdmin() || $this->isManager();
    }

    public function isAdmin(): bool
    {
        return $this->role?->code_role === Role::ADMIN;
    }

    public function isManager(): bool
    {
        return $this->role?->code_role === Role::MANAGER;
    }

    public function isSupervisor(): bool
    {
        return $this->role?->code_role === Role::SUPERVISOR;
    }

    public function isFreelance(): bool
    {
        return $this->role?->code_role === Role::FREELANCE;
    }

    /**
     * Accounts without task.view_all (Freelance) only get the summary of a task they are not an active PIC of.
     */
    public function seesAllTaskDetails(): bool
    {
        return $this->hasPermission(Permission::TASK_VIEW_ALL);
    }

    public function canManagePromo(): bool
    {
        return $this->is_active && in_array($this->role?->code_role, [
            Role::ADMIN,
            Role::MANAGER,
            Role::SUPERVISOR,
            Role::EMPLOYEE,
        ], true);
    }

    /**
     * Whether the account's role grants the permission (see Permission). A permission only says what the role may do
     * in general; division, PIC, status, and field rules are still checked separately.
     */
    public function hasPermission(string $code): bool
    {
        return (bool) $this->role?->hasPermission($code);
    }

    /**
     * Codes of every permission the account's role grants, sorted.
     *
     * @return array<int, string>
     */
    public function permissionCodes(): array
    {
        return $this->role?->permissions->pluck('code')->sort()->values()->all() ?? [];
    }
}
