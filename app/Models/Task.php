<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** PIC assignments live exclusively in task_assignments. */
#[Fillable([
    'title', 'description', 'category_id', 'category_other_description', 'division_id', 'platform_id', 'creator_id', 'priority', 'status',
    'start_date', 'deadline', 'requires_review', 'evidence_required', 'completed_at', 'archived_at', 'archived_by', 'unarchived_at',
    'deleted_by',
])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Fields an Admin or the division's Manager may change through the edit form. PICs are changed through the
     * assignment endpoint, not this form.
     */
    public const EDITABLE_FIELDS = [
        'title', 'description', 'category_id', 'category_other_description', 'division_id', 'platform_id', 'priority',
        'status', 'start_date', 'deadline',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version' => 1,
    ];

    protected static function booted(): void
    {
        // A pending request was filed for the owner the task had then, whichever way the task moved since.
        static::updated(function (Task $task) {
            if ($task->wasChanged('division_id')) {
                $task->taskRequests()->where('status', TaskRequest::PENDING)
                    ->update(['status' => TaskRequest::CANCELLED, 'decided_at' => now()]);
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
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'start_date' => 'date',
            'deadline' => 'date',
            'requires_review' => 'boolean',
            'evidence_required' => 'boolean',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
            'unarchived_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * History, newest first.
     */
    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(TaskEvidence::class)->latest()->chaperone();
    }

    /**
     * review decisions, newest first.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(TaskReview::class)->withCycle()->orderByDesc('created_at')->orderByDesc('id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class)->withTrashed();
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'creator_id');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'deleted_by');
    }

    /**
     * Every assignment, active and ended, oldest first.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->orderBy('assigned_at')->orderBy('id');
    }

    public function activeAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->whereNull('unassigned_at');
    }

    /**
     * The active PICs, by name.
     */
    public function pics(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'task_assignments')
            ->wherePivotNull('unassigned_at')
            ->withPivot(['id', 'assigned_by', 'assigned_at'])
            ->orderBy('accounts.fullname')
            ->orderBy('accounts.id');
    }

    /**
     * Collaborating divisions, besides the owning division in division_id. Attaching the owning division is
     * rejected by TaskDivision.
     */
    public function collaboratingDivisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'task_divisions')
            ->using(TaskDivision::class)
            // created_at is set by TaskDivision; listing it here would make Laravel also write a missing updated_at.
            ->withPivot(['added_by']);
    }

    /**
     * Tasks the account is an active PIC of. A subquery, not a join, so a task with several PICs is listed once.
     */
    public function scopeAssignedTo(Builder $query, Account $account): void
    {
        $query->whereHas('activeAssignments', fn (Builder $query) => $query->where('account_id', $account->id));
    }

    /**
     * Comments and replies, oldest first.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Every active account sees every task, at least as a summary; detailVisibleTo() decides how much of it.
     * Seeing a task never grants changing it. An inactive account sees nothing.
     */
    public function scopeVisibleTo(Builder $query, Account $account): void
    {
        if (! $account->is_active) {
            $query->whereRaw('1 = 0');
        }
    }

    /**
     * Whether the account may open the task's detail, discussion, history, reviews, and evidence.
     */
    public function detailVisibleTo(Account $account): bool
    {
        return $account->is_active && ($account->seesAllTaskDetails() || $this->assignedTo($account));
    }

    /**
     * Whether the account was one of the task's PICs in the current cycle, released or not. Such a reviewer may not
     * approve it. A cycle starts when the task is created or reopened, like in resubmitsTo().
     */
    public function hasBeenPic(Account $account): bool
    {
        // Lists eager load both relations so this does not query once per task.
        $reopenedAt = $this->latestReopening?->created_at;

        return $this->assignments->where('account_id', $account->id)->contains(
            fn (TaskAssignment $assignment) => $reopenedAt === null
                || $assignment->unassigned_at === null
                || $assignment->unassigned_at >= $reopenedAt,
        );
    }

    public function latestReopening(): HasOne
    {
        return $this->hasOne(TaskActivity::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => $query->where('action', TaskActivity::REOPENED),
        );
    }

    public function taskRequests(): HasMany
    {
        return $this->hasMany(TaskRequest::class);
    }

    /**
     * Who may add or release PICs and forward the task: an account with task.assign that manages the task.
     */
    public function assignableBy(Account $account): bool
    {
        return $this->managedBy($account, Permission::TASK_ASSIGN);
    }

    /**
     * Who may move the task to another division: Admin and Managers, who work across divisions. A Supervisor manages
     * the PICs of their own division's tasks but does not hand them to another division.
     */
    public function forwardableBy(Account $account): bool
    {
        return $this->assignableBy($account) && $account->assignsPicsAcrossDivisions();
    }

    /**
     * Whether the account manages this task: Admin and Managers for every division, a Supervisor for the division
     * they manage. With a permission, the account's role must also grant it. Staff and Freelance never manage a
     * task; they work on it as its PIC.
     */
    public function managedBy(Account $account, ?string $permission = null): bool
    {
        return $account->is_active
            && self::managesDivision($account, $this->division_id)
            && ($permission === null || $account->hasPermission($permission));
    }

    /**
     * The management scope of a role: Admin and Manager cover every division, a Supervisor their own division.
     */
    public static function managesDivision(Account $account, ?int $divisionId): bool
    {
        return $account->isAdmin()
            || $account->isManager()
            || ($account->isSupervisor() && $account->division_id !== null && $divisionId === $account->division_id);
    }

    /**
     * Whether the account is one of the task's active PICs. Every active PIC may run the shared workflow.
     */
    public function assignedTo(Account $account): bool
    {
        if (! $account->is_active) {
            return false;
        }

        if ($this->relationLoaded('pics')) {
            return $this->pics->contains('id', $account->id);
        }

        return $this->activeAssignments()->where('account_id', $account->id)->exists();
    }

    public function hasActivePic(): bool
    {
        return $this->relationLoaded('pics') ? $this->pics->isNotEmpty() : $this->activeAssignments()->exists();
    }

    /**
     * Why a task without an active PIC cannot change status, worded for the status it leaves. A reopened task can sit
     * in On Process with no PIC, so the Back Log wording would be wrong there.
     */
    public static function missingPicMessage(TaskStatus $from): string
    {
        return $from === TaskStatus::Backlog
            ? 'Tetapkan PIC sebelum memindahkan tugas dari Back Log.'
            : "Tugas ini belum memiliki PIC aktif. Tetapkan PIC sebelum memindahkan tugas dari {$from->label()}.";
    }

    /**
     * Seeing a task is not editing it: Admin, Managers, and the division's Supervisor may edit it until it is Done,
     * its PIC only while there is a status step for them to take. Otherwise the task is read-only.
     */
    public function updatableBy(Account $account): bool
    {
        return ($this->managedBy($account, Permission::TASK_UPDATE) && $this->status !== TaskStatus::Done)
            || $this->nextStatusesFor($account) !== [];
    }

    /**
     * Statuses the account may move the task to from its current one: every active PIC, and Admin, a Manager, or the
     * division's Supervisor, moves it from Back Log up to Ready Review; only those reviewers start the review or
     * finish a task. Leaving On Review is a review decision, never a plain move.
     *
     * @return array<int, TaskStatus>
     */
    public function nextStatusesFor(Account $account): array
    {
        if ($this->status->decidedByReview()) {
            return [];
        }

        return array_values(array_filter(
            $this->status->nextStatuses(),
            fn (TaskStatus $status) => $this->movesStatusFor($account, $status),
        ));
    }

    /**
     * Whether the account may review this task: Admin and Managers for every division, a Supervisor for their own.
     * A reviewer who was ever its PIC may request a revision but not approve. Staff and Freelance never review.
     */
    public function reviewableBy(Account $account): bool
    {
        return $this->managedBy($account, Permission::TASK_REVIEW);
    }

    /**
     * Who takes part in the task's discussion: Admin and Managers for every division, the Supervisor of its division,
     * and its active PICs. A PIC who was released, and anyone else, only reads it.
     */
    public function commentableBy(Account $account): bool
    {
        return $this->managedBy($account) || $this->assignedTo($account);
    }

    /**
     * Whether the account may add a comment right now: a Done task keeps its discussion read-only.
     */
    public function acceptsCommentFrom(Account $account): bool
    {
        return $this->status !== TaskStatus::Done && $this->commentableBy($account);
    }

    /**
     * Whether the account may approve the task or request a revision right now.
     */
    public function awaitsDecisionFrom(Account $account): bool
    {
        return $this->status === TaskStatus::OnReview && $this->reviewableBy($account);
    }

    /**
     * Why the account may not move the task from its current status to the given one, or null when it may.
     */
    public function statusChangeDenialFor(Account $account, TaskStatus $status): ?string
    {
        $from = $this->status;

        if (! $from->canMoveTo($status)) {
            $reason = "Status tidak dapat diubah dari {$from->label()} ke {$status->label()}.";

            return $status === TaskStatus::Done
                ? $reason.' Tugas wajib melalui Ready Review dan On Review sebelum Done.'
                : $reason;
        }

        if (! $this->movesStatusFor($account, $status)) {
            return $status->reachedByReviewer()
                ? "Hanya Admin, Manajer, atau Supervisor divisi yang dapat mengubah status dari {$from->label()} ke {$status->label()}."
                : "Hanya PIC aktif, Admin, Manajer, atau Supervisor divisi yang dapat mengubah status dari {$from->label()} ke {$status->label()}.";
        }

        if ($from->decidedByReview()) {
            return 'Keputusan review diberikan melalui Approve atau Request Revision.';
        }

        if ($from === TaskStatus::InProgress && ! $this->evidences()->exists()) {
            return "Unggah evidence terlebih dahulu sebelum mengubah status ke {$status->label()}.";
        }

        return null;
    }

    /**
     * Whether handing the task to review now is a resubmission: a revision was requested in the current cycle. The
     * cycle starts when the task is created or reopened, so the first submission after a Reopen is a normal one even
     * though the task has older reviews. Both events are read from the history, in id order.
     */
    public function resubmitsTo(TaskStatus $status): bool
    {
        if ($status !== TaskStatus::ReadyReview) {
            return false;
        }

        $latest = $this->activities()
            ->whereIn('action', [TaskActivity::REOPENED, TaskActivity::REVISION_REQUESTED])
            ->latest('id')
            ->value('action');

        return $latest === TaskActivity::REVISION_REQUESTED;
    }

    /**
     * Whether the account may make a move into the given status: an active PIC or an account that manages the task
     * up to Ready Review, and only an account that manages it with task.review into On Review or Done. Being a PIC
     * does not take that away, so a Manager or Supervisor may also move their own task.
     */
    private function movesStatusFor(Account $account, TaskStatus $status): bool
    {
        if (! $account->hasPermission(Permission::TASK_CHANGE_STATUS)) {
            return false;
        }

        return $status->reachedByReviewer()
            ? $this->managedBy($account, Permission::TASK_REVIEW)
            : $this->assignedTo($account) || $this->managedBy($account);
    }

    /**
     * Editable fields the account may not change in the task's current condition, with the reason.
     *
     * @return array<string, string>
     */
    public function lockedFieldsFor(Account $account): array
    {
        if (! $this->managedBy($account, Permission::TASK_UPDATE)) {
            return collect(self::EDITABLE_FIELDS)
                ->reject(fn (string $field) => $field === 'status')
                ->mapWithKeys(fn (string $field) => [$field => 'PIC hanya dapat mengubah status tugas.'])
                ->all();
        }

        if ($this->status === TaskStatus::Done) {
            return collect(self::EDITABLE_FIELDS)
                ->mapWithKeys(fn (string $field) => [$field => 'Tugas yang sudah selesai tidak dapat diubah.'])
                ->all();
        }

        $locked = [];

        if (! $this->forwardableBy($account)) {
            $locked['division_id'] = 'Hanya Admin dan Manajer yang dapat memindahkan tugas ke divisi lain.';
        }

        return $locked;
    }

    /**
     * Tasks that are not archived: what the Board and the active lists show.
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('tasks.archived_at');
    }

    /**
     * Archived tasks, which only the Archive list shows.
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('tasks.archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Whether the account may delete the task right now: it manages the task with task.delete. A Done task, archived
     * or not, may be deleted too, but only with a reason (checked by DeleteTaskRequest).
     */
    public function deletableBy(Account $account): bool
    {
        return $this->managedBy($account, Permission::TASK_DELETE);
    }

    /**
     * Whether the account may reopen the task: it is Done and the account manages it. Admin, Managers, and the
     * division's Supervisor only; Staff and Freelance never, not even as its PIC.
     */
    public function reopenableBy(Account $account): bool
    {
        return $this->status === TaskStatus::Done && $this->managedBy($account, Permission::TASK_UPDATE);
    }

    /**
     * Whether the account may archive the task: it is Done, not archived yet, and the account manages it.
     */
    public function archivableBy(Account $account): bool
    {
        return $this->status === TaskStatus::Done
            && ! $this->isArchived()
            && $this->managedBy($account, Permission::TASK_UPDATE);
    }

    /**
     * Whether the account may bring the task back from the archive.
     */
    public function unarchivableBy(Account $account): bool
    {
        return $this->isArchived() && $this->managedBy($account, Permission::TASK_UPDATE);
    }

    /**
     * Why the account may not add or release PICs right now, or null when it may.
     */
    public function assignmentLockFor(Account $account): ?string
    {
        return match (true) {
            ! $this->assignableBy($account) => 'Anda tidak berwenang mengatur PIC tugas ini.',
            $this->status === TaskStatus::Done => 'Tugas yang sudah selesai tidak dapat diubah.',
            $this->status->inReview() => 'PIC tidak dapat diganti selama tugas dalam tahap review.',
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    public function editableFieldsFor(Account $account): array
    {
        if (! $this->updatableBy($account)) {
            return [];
        }

        $fields = array_diff(self::EDITABLE_FIELDS, array_keys($this->lockedFieldsFor($account)));

        if ($this->nextStatusesFor($account) === []) {
            $fields = array_diff($fields, ['status']);
        }

        return array_values($fields);
    }
}
