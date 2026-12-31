<?php

namespace App\Services;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Exceptions\DuplicateTaskSubmissionException;
use App\Exceptions\TaskVersionConflictException;
use App\Http\Requests\Task\StoreTaskEvidenceRequest;
use App\Models\Account;
use App\Models\Division;
use App\Models\Permission;
use App\Models\Platform;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskCategory;
use App\Models\TaskRequest;
use App\Repositories\TaskRepository;
use App\Support\TaskPeriod;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaskService
{
    /**
     * How long an identical submission from the same account is treated as a resend.
     */
    public const DUPLICATE_WINDOW_SECONDS = 10;

    public function __construct(private TaskRepository $tasks) {}

    /**
     * Tasks for the Board and Table views, plus per-status counts under the same filters.
     *
     * @param  array{scope?: string, search: ?string, division: ?string, priority: ?string, status: ?string, pic_id?: ?int, period?: ?TaskPeriod}  $filters
     * @return array{tasks: Collection<int, Task>|LengthAwarePaginator, status_counts: array<string, int>}
     */
    public function list(Account $account, array $filters, string $sort, string $direction, ?int $perPage): array
    {
        $query = $this->tasks->visible($account, $filters);
        $statusCounts = $this->tasks->countByStatus($query);

        // Sorting by a field a task summary does not show would reveal its order.
        if (! $account->seesAllTaskDetails() && in_array($sort, ['priority', 'pic', 'start_date'], true)) {
            $sort = 'created_at';
        }

        $query = $this->tasks->sort($query, $sort, $direction)->with(['division', 'pics', 'assignments', 'latestReopening'])->withCount(['evidences', 'comments', 'activities']);

        return [
            'tasks' => $perPage ? $query->paginate($perPage)->withQueryString() : $query->get(),
            'status_counts' => $statusCounts,
        ];
    }

    /**
     * The task as the Calendar pop-up shows it, reloaded so the summary is never older than the database.
     */
    public function preview(Task $task): Task
    {
        return $task->refresh()->load(['division', 'pics'])->loadCount('evidences');
    }

    public function detail(Task $task): Task
    {
        return $task->load([
            'category', 'division', 'platform', 'pics', 'creator', 'activities.actor', 'evidences.submitter', 'reviews.reviewer',
            'assignments.account', 'assignments.assigner', 'assignments.unassigner',
        ])->loadCount('evidences');
    }

    /**
     * Create a task from validated input. The creator is the logged-in account, every task starts at
     * Back Log and requires review and evidence. Each chosen PIC gets an
     * active assignment made by the creator.
     *
     * @param  array<string, mixed>  $data
     *
     * The duplicate guard is an atomic cache lock that is kept for the duplicate window, so of two identical
     * requests arriving at the same time only one acquires it. The cache store must support atomic locks
     * (database, redis, memcached) and be shared by every app server; the default database store is.
     *
     * @throws DuplicateTaskSubmissionException When the same account sent the same task moments ago.
     */
    public function create(Account $creator, array $data): Task
    {
        $picIds = $this->picIds($data['pic_ids'] ?? []);
        unset($data['pic_ids']);

        $attributes = [
            ...$data,
            'creator_id' => $creator->id,
            'priority' => $data['priority'] ?? TaskPriority::Medium->value,
            'status' => TaskStatus::Backlog->value,
            'requires_review' => true,
            'evidence_required' => true,
            'category_other_description' => $this->otherDescription($data['category_id'] ?? null, $data['category_other_description'] ?? null),
        ];

        $lock = Cache::lock(
            $this->submissionFingerprint([...$attributes, 'pic_ids' => $picIds->sort()->values()->all()]),
            self::DUPLICATE_WINDOW_SECONDS,
        );

        if (! $lock->get()) {
            throw new DuplicateTaskSubmissionException;
        }

        try {
            $task = DB::transaction(function () use ($creator, $attributes, $picIds) {
                $this->lockSelectableCategory($attributes['category_id'] ?? null);
                $task = Task::create($attributes);
                $now = now();

                foreach ($picIds as $picId) {
                    $task->assignments()->create(['account_id' => $picId, 'assigned_by' => $creator->id, 'assigned_at' => $now]);
                }

                app(NotificationService::class)->send($picIds->all(), 'task.assigned', app(NotificationService::class)->taskPayload($task, 'Tugas baru ditugaskan'), $creator);

                $task->activities()->create(['account_id' => $creator->id, 'action' => TaskActivity::CREATED]);

                return $task;
            });
        } catch (Throwable $e) {
            $lock->release();

            throw $e;
        }

        return $this->detail($task);
    }

    /**
     * Apply an edit from an Admin, the division's Manager, or the task's PIC (status only). Only fields whose value actually changes are
     * checked against the task's current condition, so a form that resends unchanged values still saves.
     *
     * The edit must carry the version it was based on; the row is locked while that is compared, so of two
     * edits based on the same version only the first is saved and the second gets a conflict instead of
     * silently overwriting it.
     *
     * @param  array<string, mixed>  $data  Validated input including version.
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the editor loaded it.
     * @throws ValidationException When a change breaks the field, workflow, assignment, or review rules.
     */
    public function update(Account $editor, Task $task, array $data): Task
    {
        $baseVersion = (int) $data['version'];
        unset($data['version']);

        DB::transaction(function () use ($editor, $task, $data, $baseVersion) {
            $locked = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $baseVersion) {
                throw new TaskVersionConflictException($locked->version);
            }

            $lockedFields = $locked->lockedFieldsFor($editor);
            // The move is judged on the task as it was loaded, before the edit changes its review or PIC.
            $statusDenial = $this->statusDenial($editor, $locked, $data['status'] ?? null);

            $locked->fill($data);
            // A locked description is left as sent, so guardChanges rejects it instead of it being dropped here.
            if ($locked->isDirty(['category_id', 'category_other_description'])
                && ! isset($lockedFields['category_other_description'])) {
                $locked->category_other_description = $this->otherDescription($locked->category_id, $locked->category_other_description);
            }

            if (! $locked->isDirty()) {
                return;
            }

            $this->guardChanges($locked, $statusDenial, $lockedFields);

            // A category the task already has may stay, even when it was deactivated since.
            if ($locked->isDirty('category_id')) {
                $this->lockSelectableCategory($locked->category_id);
            }

            if ($locked->isDirty('status')) {
                $locked->completed_at = $locked->status === TaskStatus::Done ? now() : null;
            }

            $resubmitted = $locked->isDirty('status') && $locked->resubmitsTo($locked->status);
            $changes = $this->describeChanges($locked);
            $divisionMoved = $locked->isDirty('division_id');

            $locked->version = $baseVersion + 1;
            $locked->save();

            if ($locked->status === TaskStatus::ReadyReview && $locked->wasChanged('status')) {
                $notifications = app(NotificationService::class);
                $title = $resubmitted ? 'Hasil revisi diajukan ulang' : 'Tugas siap direview';
                $notifications->send($notifications->taskSupervisors($locked), 'task.ready_review', [...$notifications->taskPayload($locked, $title), 'resubmitted' => $resubmitted], $editor);
            }

            if ($divisionMoved) {
                $this->dropOwnerFromCollaborators($locked);
            }

            $locked->activities()->create([
                'account_id' => $editor->id,
                'action' => $resubmitted ? TaskActivity::RESUBMITTED : TaskActivity::UPDATED,
                'changes' => $changes,
            ]);
        });

        return $this->detail($task->refresh());
    }

    /**
     * Delete the task (soft delete): it leaves every list, board, calendar, timeline, archive, and count, while its
     * history, evidence, reviews, and assignments stay stored. Who deleted it is kept in deleted_by and in the history.
     * A Done task, archived or not, is deleted with a reason, which is kept in the history too.
     *
     * @param  array{version: int|string, reason?: ?string}  $data
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     * @throws ValidationException When a Done task is deleted without a reason.
     */
    public function delete(Account $actor, Task $task, array $data): void
    {
        $baseVersion = (int) $data['version'];
        $reason = $this->reason($data);

        DB::transaction(function () use ($actor, $task, $baseVersion, $reason) {
            $locked = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $baseVersion) {
                throw new TaskVersionConflictException($locked->version);
            }

            if ($locked->status === TaskStatus::Done && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Alasan penghapusan wajib diisi untuk tugas yang sudah selesai.']);
            }

            $locked->deleted_by = $actor->id;
            $locked->version = $baseVersion + 1;
            $locked->save();

            $locked->delete();

            $locked->activities()->create([
                'account_id' => $actor->id,
                'action' => TaskActivity::DELETED,
                'changes' => $reason === null ? null : ['reason' => ['old' => null, 'new' => $reason]],
            ]);
        });
    }

    /**
     * Reopen a Done task: it goes back to On Process (in progress) with completed_at cleared, and leaves the archive if it was archived.
     * Its PICs, evidence, comments, reviews, and history stay as they are. It must go through work, evidence, and
     * review again before it can be Done. The reason is kept in the history.
     *
     * @param  array{version: int|string, reason: string}  $data
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     * @throws ValidationException When the task is not Done.
     */
    public function reopen(Account $actor, Task $task, array $data): Task
    {
        $baseVersion = (int) $data['version'];
        $reason = $this->reason($data);

        DB::transaction(function () use ($actor, $task, $baseVersion, $reason) {
            $locked = $this->lockedForPostCompletion($task, $baseVersion);

            if ($locked->status !== TaskStatus::Done) {
                throw ValidationException::withMessages(['status' => 'Hanya tugas yang sudah selesai yang dapat dibuka kembali.']);
            }

            if ($reason === null) {
                throw ValidationException::withMessages(['reason' => 'Alasan membuka kembali tugas wajib diisi.']);
            }

            $changes = ['status' => ['old' => $locked->status->value, 'new' => TaskStatus::InProgress->value]];

            if ($locked->isArchived()) {
                $changes['archived_at'] = ['old' => $locked->archived_at->toIso8601ZuluString(), 'new' => null];
            }

            $locked->status = TaskStatus::InProgress;
            $locked->completed_at = null;
            $locked->archived_at = null;
            $locked->archived_by = null;
            $locked->unarchived_at = null;
            $locked->version = $baseVersion + 1;
            $locked->save();

            // Requests filed in the finished cycle must be filed again if they are still wanted.
            $locked->taskRequests()->where('status', TaskRequest::PENDING)
                ->update(['status' => TaskRequest::CANCELLED, 'decided_at' => now()]);

            $locked->activities()->create([
                'account_id' => $actor->id,
                'action' => TaskActivity::REOPENED,
                'changes' => [...$changes, 'reason' => ['old' => null, 'new' => $reason]],
            ]);
        });

        return $this->detail($task->refresh());
    }

    /**
     * Archive a Done task: it leaves the Board and the active lists and only the Archive list shows it, read-only.
     *
     * @param  array{version: int|string}  $data
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     * @throws ValidationException When the task is not Done or already archived.
     */
    public function archive(Account $actor, Task $task, array $data): Task
    {
        DB::transaction(function () use ($actor, $task, $data) {
            $this->archiveLocked($this->lockedForPostCompletion($task, (int) $data['version']), $actor);
        });

        return $this->detail($task->refresh());
    }

    /**
     * Archive several Done tasks in one action. All or nothing: when one of them cannot be archived, none is and the
     * error names it.
     *
     * @param  array{tasks: array<int, array{id: int|string, version: int|string}>}  $data
     * @return int How many tasks were archived.
     *
     * @throws TaskVersionConflictException When one of the tasks was saved by someone else after the actor loaded it.
     * @throws ValidationException When one of the tasks is missing, not Done, already archived, or not the actor's to manage.
     */
    public function bulkArchive(Account $actor, array $data): int
    {
        return DB::transaction(function () use ($actor, $data) {
            // Locked in id order, so two bulk actions over the same tasks cannot wait on each other.
            $entries = collect($data['tasks'])->sortBy(fn (array $entry) => (int) $entry['id'])->values();

            foreach ($entries as $index => $entry) {
                $locked = Task::query()->whereKey((int) $entry['id'])->lockForUpdate()->first();

                if ($locked === null || ! $locked->detailVisibleTo($actor)) {
                    throw ValidationException::withMessages(["tasks.{$index}.id" => 'Tugas tidak ditemukan.']);
                }

                if (! $locked->managedBy($actor, Permission::TASK_UPDATE)) {
                    throw ValidationException::withMessages(["tasks.{$index}.id" => "Anda tidak berwenang mengarsipkan tugas \"{$locked->title}\"."]);
                }

                if ($locked->version !== (int) $entry['version']) {
                    throw new TaskVersionConflictException($locked->version);
                }

                $this->archiveLocked($locked, $actor, "tasks.{$index}.id");
            }

            return $entries->count();
        });
    }

    /**
     * Bring an archived task back to the active Done list.
     *
     * @param  array{version: int|string}  $data
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     * @throws ValidationException When the task is not archived.
     */
    public function unarchive(Account $actor, Task $task, array $data): Task
    {
        DB::transaction(function () use ($actor, $task, $data) {
            $baseVersion = (int) $data['version'];
            $locked = $this->lockedForPostCompletion($task, $baseVersion);

            if (! $locked->isArchived()) {
                throw ValidationException::withMessages(['archived_at' => 'Tugas ini tidak berada di arsip.']);
            }

            $changes = ['archived_at' => ['old' => $locked->archived_at->toIso8601ZuluString(), 'new' => null]];

            $locked->archived_at = null;
            $locked->archived_by = null;
            $locked->unarchived_at = now();
            $locked->version = $baseVersion + 1;
            $locked->save();

            $locked->activities()->create([
                'account_id' => $actor->id,
                'action' => TaskActivity::UNARCHIVED,
                'changes' => $changes,
            ]);
        });

        return $this->detail($task->refresh());
    }

    /**
     * Archive the Done tasks that finished more than the given number of days ago, as the system: there is no actor,
     * and the history says so. Run daily by the scheduler (tasks:auto-archive). A task someone took out of the archive by
     * hand (unarchived_at) is skipped while it stays Done; reopening it clears that, so the rule applies again from its
     * next completion.
     *
     * @return int How many tasks were archived.
     */
    public function autoArchive(int $days): int
    {
        $cutoff = now()->subDays($days);
        $archived = 0;

        Task::query()
            ->active()
            ->where('status', TaskStatus::Done->value)
            ->whereNull('unarchived_at')
            ->where('completed_at', '<=', $cutoff)
            ->orderBy('id')
            ->pluck('id')
            ->chunk(100)
            ->each(function ($ids) use ($cutoff, &$archived) {
                foreach ($ids as $id) {
                    DB::transaction(function () use ($id, $cutoff, &$archived) {
                        $locked = Task::query()->whereKey($id)->lockForUpdate()->first();

                        // Reopened, archived, or deleted by someone since the list was read.
                        if ($locked === null
                            || $locked->status !== TaskStatus::Done
                            || $locked->isArchived()
                            || $locked->unarchived_at !== null
                            || $locked->completed_at === null
                            || $locked->completed_at->gt($cutoff)) {
                            return;
                        }

                        $this->archiveLocked($locked, null);
                        $archived++;
                    });
                }
            });

        return $archived;
    }

    /**
     * The task row locked for a post-completion action, after checking the version the action was based on.
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     */
    private function lockedForPostCompletion(Task $task, int $baseVersion): Task
    {
        $locked = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

        if ($locked->version !== $baseVersion) {
            throw new TaskVersionConflictException($locked->version);
        }

        return $locked;
    }

    /**
     * Archive a locked task, by the actor or, without one, by the system.
     *
     * @throws ValidationException When the task is not Done or already archived.
     */
    private function archiveLocked(Task $locked, ?Account $actor, string $errorKey = 'status'): void
    {
        if ($locked->status !== TaskStatus::Done) {
            throw ValidationException::withMessages([$errorKey => "Hanya tugas yang sudah selesai yang dapat diarsipkan: \"{$locked->title}\" berstatus {$locked->status->label()}."]);
        }

        if ($locked->isArchived()) {
            throw ValidationException::withMessages([$errorKey => "Tugas \"{$locked->title}\" sudah berada di arsip."]);
        }

        $locked->archived_at = now();
        $locked->archived_by = $actor?->id;
        $locked->version = $locked->version + 1;
        $locked->save();

        $locked->activities()->create([
            'account_id' => $actor?->id,
            'action' => $actor === null ? TaskActivity::AUTO_ARCHIVED : TaskActivity::ARCHIVED,
            'changes' => ['archived_at' => ['old' => null, 'new' => $locked->archived_at->toIso8601ZuluString()]],
        ]);
    }

    /**
     * The reason the actor typed, trimmed, or null when there is none.
     *
     * @param  array<string, mixed>  $data
     */
    private function reason(array $data): ?string
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        return $reason === '' ? null : $reason;
    }

    /**
     * Move the task to another status following the transition matrix: an active PIC, Admin, a Manager, or the
     * division's Supervisor moves it from Back Log up to Ready Review; only those reviewers start the review
     * (Ready Review → On Review). The decision
     * that ends a review is made through TaskReviewService. The change is appended to the history.
     *
     * @param  array{version: int|string, status: string}  $data
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     * @throws ValidationException When the move is not in the matrix, belongs to another role, still needs
     *                             evidence, or the task has no PIC.
     */
    public function changeStatus(Account $actor, Task $task, array $data): Task
    {
        $baseVersion = (int) $data['version'];

        DB::transaction(function () use ($actor, $task, $data, $baseVersion) {
            $locked = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $baseVersion) {
                throw new TaskVersionConflictException($locked->version);
            }

            $status = TaskStatus::from($data['status']);

            if ($locked->status === $status) {
                throw ValidationException::withMessages(['status' => "Tugas sudah berstatus {$status->label()}."]);
            }

            if ($denial = $locked->statusChangeDenialFor($actor, $status)) {
                throw ValidationException::withMessages(['status' => $denial]);
            }

            if (! $locked->hasActivePic()) {
                throw ValidationException::withMessages(['pic_ids' => Task::missingPicMessage($locked->status)]);
            }

            $resubmitted = $locked->resubmitsTo($status);

            $locked->status = $status;
            $locked->completed_at = $status === TaskStatus::Done ? now() : null;

            $changes = $this->describeChanges($locked);

            $locked->version = $baseVersion + 1;
            $locked->save();

            if ($status === TaskStatus::ReadyReview) {
                $notifications = app(NotificationService::class);
                $title = $resubmitted ? 'Hasil revisi diajukan ulang' : 'Tugas siap direview';
                $notifications->send($notifications->taskSupervisors($locked), 'task.ready_review', [...$notifications->taskPayload($locked, $title), 'resubmitted' => $resubmitted], $actor);
            }

            $locked->activities()->create([
                'account_id' => $actor->id,
                'action' => $resubmitted ? TaskActivity::RESUBMITTED : TaskActivity::STATUS_CHANGED,
                'changes' => $changes,
            ]);
        });

        return $this->detail($task->refresh());
    }

    /**
     * Set the task's PICs to the given list, and optionally forward it to another division (Admin only). Only the
     * difference is applied: PICs missing from the list are released (their row is kept with who released them and
     * when), new ones get an active assignment, and PICs that stay are not touched. The status is left as it is.
     *
     * The task row is locked for the whole change, so two assignment requests run one after the other; the unique
     * index on active assignments is the last guard against an account being an active PIC twice.
     *
     * @param  array{version: int|string, pic_ids: array<int, int|string>, division_id?: int|string, note?: ?string}  $data
     *
     * @throws TaskVersionConflictException When the task was saved by someone else after the actor loaded it.
     * @throws ValidationException When the actor may not assign or forward, the PICs are locked by the task's status,
     *                             nothing would change, or a task past Back Log would be left without a PIC.
     */
    public function assign(Account $actor, Task $task, array $data): Task
    {
        $baseVersion = (int) $data['version'];
        $picIds = $this->picIds($data['pic_ids']);

        DB::transaction(function () use ($actor, $task, $data, $baseVersion, $picIds) {
            $locked = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $baseVersion) {
                throw new TaskVersionConflictException($locked->version);
            }

            if ($reason = $locked->assignmentLockFor($actor)) {
                throw ValidationException::withMessages(['pic_ids' => $reason]);
            }

            $active = $locked->activeAssignments()->get()->keyBy('account_id');
            $released = $active->keys()->diff($picIds)->values();
            $added = $picIds->diff($active->keys())->values();
            $divisionId = (int) ($data['division_id'] ?? $locked->division_id);
            $forwarded = $divisionId !== $locked->division_id;

            if ($forwarded && ! $locked->forwardableBy($actor)) {
                throw ValidationException::withMessages(['division_id' => 'Hanya Admin dan Manajer yang bisa memindahkan tugas ke divisi lain.']);
            }

            if (! $forwarded && $added->isEmpty() && $released->isEmpty()) {
                throw ValidationException::withMessages(['pic_ids' => 'Tidak ada perubahan PIC.']);
            }

            if ($picIds->isEmpty() && $locked->status !== TaskStatus::Backlog) {
                throw ValidationException::withMessages(['pic_ids' => 'PIC wajib diisi untuk tugas yang tidak berstatus Back Log.']);
            }

            $changes = [];

            if ($added->isNotEmpty() || $released->isNotEmpty()) {
                $changes['pics'] = ['old' => $this->picReferences($active->keys()), 'new' => $this->picReferences($picIds)];
            }

            $now = now();

            foreach ($released as $accountId) {
                $active[$accountId]->update(['unassigned_by' => $actor->id, 'unassigned_at' => $now]);
            }

            foreach ($added as $accountId) {
                $locked->assignments()->create([
                    'account_id' => $accountId,
                    'assigned_by' => $actor->id,
                    'assigned_at' => $now,
                    'note' => $data['note'] ?? null,
                ]);
            }

            $locked->division_id = $divisionId;
            $changes += $this->describeChanges($locked);

            $locked->version = $baseVersion + 1;
            $locked->save();

            $notifications = app(NotificationService::class);
            if ($added->isNotEmpty()) {
                $notifications->send($added->all(), 'task.assigned', $notifications->taskPayload($locked, 'Tugas baru ditugaskan'), $actor);
            }
            if ($released->isNotEmpty()) {
                $notifications->send($released->all(), 'task.unassigned', $notifications->taskPayload($locked, 'Penugasan tugas dilepas', null, ''), $actor);
            }

            if ($forwarded) {
                $this->dropOwnerFromCollaborators($locked);
            }

            $locked->activities()->create([
                'account_id' => $actor->id,
                'action' => match (true) {
                    $added->isNotEmpty() && $released->isNotEmpty() => TaskActivity::REASSIGNED,
                    $added->isNotEmpty() => TaskActivity::ASSIGNED,
                    $released->isNotEmpty() => TaskActivity::UNASSIGNED,
                    default => TaskActivity::UPDATED,
                },
                'changes' => $changes,
            ]);
        });

        return $this->detail($task->refresh());
    }

    /**
     * Choices for the Assign PIC form: the current PICs, the divisions the task may be forwarded to (every division
     * for Admin and Managers, otherwise only its own), the accounts the actor may add as PIC, and the reason the PICs
     * cannot be changed right now, if any.
     *
     * @return array<string, mixed>
     */
    public function assignmentOptions(Account $actor, Task $task): array
    {
        $task->loadMissing(['pics', 'division']);

        return [
            'current_pics' => $task->pics->map(fn (Account $pic) => $pic->only(['id', 'fullname']))->values()->all(),
            'current_division' => $task->division->only(['id', 'code_division', 'name']),
            'can_change_division' => $task->forwardableBy($actor),
            'locked_reason' => $task->assignmentLockFor($actor),
            'divisions' => Division::query()
                ->unless($task->forwardableBy($actor), fn (Builder $query) => $query->whereKey($task->division_id))
                ->orderBy('name')
                ->get(['id', 'code_division', 'name'])
                ->map(fn (Division $division) => $division->only(['id', 'code_division', 'name']))
                ->all(),
            'pics' => $this->picOptions($actor),
            // Targets a Supervisor may only propose: PICs of other divisions and divisions to forward to.
            ...($actor->can('requestDivision', $task) ? [
                'request_pics' => Account::query()->assignableAsPic()
                    ->where(fn (Builder $query) => $query->whereNull('division_id')->orWhere('division_id', '!=', $task->division_id))
                    ->whereNotIn('id', $task->pics->modelKeys())
                    ->orderBy('fullname')
                    ->get(['id', 'fullname'])
                    ->map(fn (Account $pic) => $pic->only(['id', 'fullname']))
                    ->all(),
                'request_divisions' => Division::query()->whereKeyNot($task->division_id)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Division $division) => $division->only(['id', 'name']))
                    ->all(),
            ] : []),
        ];
    }

    /**
     * Options for the Create Task form: the divisions the account may create tasks for, the accounts it may assign as
     * PIC, task categories with their review configuration, platforms, and enums.
     *
     * @return array<string, mixed>
     */
    public function createOptions(Account $account): array
    {
        return [
            'divisions' => Division::query()
                ->taskCreatableBy($account)
                ->orderBy('name')
                ->get(['id', 'code_division', 'name'])
                ->map(fn (Division $division) => $division->only(['id', 'code_division', 'name']))
                ->all(),
            'pics' => $this->picOptions($account),
            'categories' => TaskCategory::query()
                ->selectable()
                ->get()
                ->map(fn (TaskCategory $category) => $category->only(['id', 'code', 'name', 'description']))
                ->all(),
            'platforms' => Platform::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Platform $platform) => $platform->only(['id', 'name']))
                ->all(),
            'priorities' => collect(TaskPriority::cases())
                ->map(fn (TaskPriority $priority) => ['value' => $priority->value, 'label' => $priority->label()])
                ->all(),
            'defaults' => [
                'priority' => TaskPriority::Medium->value,
            ],
        ];
    }

    /**
     * Every account the assigner may add as PIC (Admin and Managers: every division; a Supervisor: their own), with
     * its role and division so the form can group them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function picOptions(Account $assigner): array
    {
        return Account::query()
            ->assignableAsPicBy($assigner)
            ->with(['role', 'division'])
            ->orderBy('fullname')
            ->orderBy('id')
            ->get()
            ->map(fn (Account $pic) => [
                'id' => $pic->id,
                'fullname' => $pic->fullname,
                'role' => $pic->role->code_role,
                'division' => $pic->division?->only(['id', 'code_division', 'name']),
            ])
            ->all();
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return SupportCollection<int, int>
     */
    private function picIds(array $ids): SupportCollection
    {
        return collect($ids)->map(fn (int|string $id) => (int) $id)->unique()->values();
    }

    /**
     * PICs as they are recorded in the history: id and name at the time of the change, by name.
     *
     * @param  SupportCollection<int, int>  $ids
     * @return array<int, array{id: int, name: string}>
     */
    private function picReferences(SupportCollection $ids): array
    {
        return Account::query()
            ->whereKey($ids->all())
            ->orderBy('fullname')
            ->orderBy('id')
            ->get(['id', 'fullname'])
            ->map(fn (Account $pic) => ['id' => $pic->id, 'name' => $pic->fullname])
            ->all();
    }

    /**
     * A task's owning division is never also one of its collaborating divisions.
     */
    private function dropOwnerFromCollaborators(Task $task): void
    {
        $task->collaboratingDivisions()->detach($task->division_id);
    }

    /**
     * Identify a submission by what would be saved, not by how it was sent: key order, an omitted field
     * versus an empty one, "5" versus 5, and an explicit default versus none all give the same fingerprint.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function submissionFingerprint(array $attributes): string
    {
        $normalized = collect($attributes)
            ->reject(fn (mixed $value) => $value === null || $value === '')
            ->map(fn (mixed $value) => is_string($value) && ctype_digit($value) ? (int) $value : $value)
            ->sortKeys()
            ->all();

        return 'task-create:'.sha1(json_encode($normalized));
    }

    /**
     * Request validation ran before the transaction: check the chosen category again and hold a shared lock on
     * it, so it cannot be deactivated or deleted until the task is saved.
     *
     * @throws ValidationException
     */
    private function lockSelectableCategory(mixed $categoryId): void
    {
        if ($categoryId !== null && ! TaskCategory::query()->whereKey($categoryId)->where('is_active', true)->sharedLock()->first()) {
            throw ValidationException::withMessages([
                'category_id' => 'Kategori pekerjaan sudah nonaktif atau dihapus. Pilih kategori lain.',
            ]);
        }
    }

    /**
     * The description of the work is kept only for a task in the "Lainnya" category.
     */
    private function otherDescription(mixed $categoryId, ?string $description): ?string
    {
        return $categoryId !== null && TaskCategory::withTrashed()->find($categoryId)?->isOther() ? $description : null;
    }

    /**
     * Why the editor may not move the task, as it was before the edit, to the sent status; null when no
     * other status is sent or the move is allowed.
     */
    private function statusDenial(Account $editor, Task $task, ?string $status): ?string
    {
        if ($status === null || $status === $task->status->value) {
            return null;
        }

        return $task->statusChangeDenialFor($editor, TaskStatus::from($status));
    }

    /**
     * @param  array<string, string>  $lockedFields
     *
     * @throws ValidationException
     */
    private function rejectLockedChanges(Task $task, array $lockedFields): void
    {
        $errors = array_intersect_key($lockedFields, $task->getDirty());

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  ?string  $statusDenial  Why the sent status change is not allowed, if it is not.
     * @param  array<string, string>  $lockedFields  Fields locked in the task's condition before the edit, with the reason.
     *
     * @throws ValidationException
     */
    private function guardChanges(Task $task, ?string $statusDenial, array $lockedFields): void
    {
        $this->rejectLockedChanges($task, $lockedFields);

        if ($statusDenial !== null) {
            throw ValidationException::withMessages(['status' => $statusDenial]);
        }

        if ($task->isDirty('status') && $task->status !== TaskStatus::Backlog && ! $task->hasActivePic()) {
            throw ValidationException::withMessages(['pic_ids' => Task::missingPicMessage($task->getOriginal('status'))]);
        }
    }

    /**
     * Old and new value of each changed field. Related records are kept with their name at the time
     * of the change, so the history stays readable after they are renamed.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function describeChanges(Task $task): array
    {
        $relations = [
            'category_id' => ['category', TaskCategory::class, 'name'],
            'division_id' => ['division', Division::class, 'name'],
            'platform_id' => ['platform', Platform::class, 'name'],
        ];

        return collect($task->getDirty())
            ->keys()
            ->reject(fn (string $field) => $field === 'completed_at')
            ->mapWithKeys(function (string $field) use ($task, $relations) {
                if (isset($relations[$field])) {
                    [$name, $model, $column] = $relations[$field];

                    return [$name => [
                        'old' => $this->reference($model, $column, $task->getOriginal($field)),
                        'new' => $this->reference($model, $column, $task->{$field}),
                    ]];
                }

                return [$field => [
                    'old' => $this->plain($task->getOriginal($field)),
                    'new' => $this->plain($task->{$field}),
                ]];
            })
            ->all();
    }

    /**
     * @param  class-string<Model>  $model
     * @return array{id: int, name: ?string}|null
     */
    private function reference(string $model, string $column, mixed $id): ?array
    {
        // Without global scopes, so a deleted category keeps its name in the history.
        return $id === null ? null : ['id' => (int) $id, 'name' => $model::withoutGlobalScopes()->whereKey($id)->value($column)];
    }

    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof CarbonInterface => $value->toDateString(),
            default => $value,
        };
    }

    /**
     * Role, division scope, and filter options the Tasklist page needs for the logged-in account.
     *
     * @return array<string, mixed>
     */
    public function meta(Account $account): array
    {
        $account->loadMissing(['division', 'role.permissions']);

        return [
            'role' => match (true) {
                $account->isAdmin() => 'admin',
                $account->isManager() => 'manager',
                default => 'staff',
            },
            // The account's own role code (ADM, MGR, SPV, EMP, FRL) and permission codes, so the page can tell
            // Supervisor and Freelance apart from Staff. role above keeps its three values for existing callers.
            'role_code' => $account->role?->code_role,
            'permissions' => $account->permissionCodes(),
            'can_create' => $account->can('create', Task::class),
            'division' => $account->division?->code_division,
            // Admin starts on "Semua Divisi" (null); a Manager starts on the division they manage.
            'default_division' => $account->isManager() ? $account->division?->code_division : null,
            'divisions' => $this->divisionOptions($account),
            'pics' => $this->picFilterOptions($account),
            'statuses' => collect(TaskStatus::cases())
                ->map(fn (TaskStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->all(),
            'priorities' => collect(TaskPriority::cases())
                ->map(fn (TaskPriority $priority) => ['value' => $priority->value, 'label' => $priority->label()])
                ->all(),
            // The evidence upload limits, so the form shows and checks the same ones the server enforces.
            'evidence' => [
                'extensions' => StoreTaskEvidenceRequest::MIMES,
                'max_kilobytes' => StoreTaskEvidenceRequest::maxKilobytes(),
                'max_size_label' => StoreTaskEvidenceRequest::maxSizeLabel(),
            ],
        ];
    }

    /**
     * PICs the account may filter the Tasklist by: the active PICs of the tasks it may see. It follows the same
     * visibility as the list, so it names no account the list would not already show as a PIC.
     *
     * @return array<int, array{id: int, fullname: string}>
     */
    private function picFilterOptions(Account $account): array
    {
        return Account::query()
            ->whereHas('taskAssignments', fn (Builder $query) => $query
                ->whereNull('unassigned_at')
                ->whereHas('task', fn (Builder $query) => $query
                    ->visibleTo($account)
                    // PICs are not part of a task summary.
                    ->unless($account->seesAllTaskDetails(), fn (Builder $query) => $query->assignedTo($account))))
            ->orderBy('fullname')
            ->orderBy('id')
            ->get(['id', 'fullname'])
            ->map(fn (Account $pic) => $pic->only(['id', 'fullname']))
            ->all();
    }

    /**
     * Divisions the account may filter by: every division, since every active account sees the tasks of every
     * division.
     *
     * @return array<int, array{code_division: string, name: string}>
     */
    private function divisionOptions(Account $account): array
    {
        return Division::query()
            ->unless($account->is_active, fn (Builder $query) => $query->whereKey(0))
            ->orderBy('name')
            ->get(['code_division', 'name'])
            ->map(fn (Division $division) => $division->only(['code_division', 'name']))
            ->all();
    }
}
