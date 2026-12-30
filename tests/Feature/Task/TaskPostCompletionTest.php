<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskActivity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Post-completion management of a Done task: Reopen, Archive and Unarchive (single, bulk, and automatic), and Delete
 * with a reason.
 */
class TaskPostCompletionTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $finance;

    /**
     * @var array<string, Account>
     */
    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-11-16 09:00:00');

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->finance = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->accounts = [
            'admin' => $this->account(Role::ADMIN, 'admin', null),
            'manager' => $this->account(Role::MANAGER, 'manager', $this->finance),
            'supervisor' => $this->account(Role::SUPERVISOR, 'supervisor', $this->marketing),
            'staff' => $this->account(Role::EMPLOYEE, 'staff', $this->marketing),
            'freelance' => $this->account(Role::FREELANCE, 'freelance', null),
        ];
    }

    // Reopen

    public function test_admin_manager_and_the_division_supervisor_reopen_a_done_task(): void
    {
        foreach (['admin', 'manager', 'supervisor'] as $role) {
            $task = $this->doneTask(['staff']);

            $this->actingAs($this->accounts[$role])
                ->getJson("/api/tasks/{$task->id}")
                ->assertJsonPath('data.can_reopen', true);

            $this->actingAs($this->accounts[$role])
                ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Ada revisi dari klien'])
                ->assertOk()
                ->assertJsonPath('message', 'Tugas berhasil dibuka kembali.')
                ->assertJsonPath('data.status', 'in_progress')
                ->assertJsonPath('data.completed_at', null)
                ->assertJsonPath('data.version', 2);
        }
    }

    public function test_staff_and_freelance_never_reopen_even_as_pic(): void
    {
        $task = $this->doneTask(['staff', 'freelance']);

        foreach (['staff', 'freelance'] as $role) {
            $this->actingAs($this->accounts[$role])
                ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Mau revisi'])
                ->assertForbidden();
            $this->actingAs($this->accounts[$role])
                ->getJson("/api/tasks/{$task->id}")
                ->assertJsonPath('data.can_reopen', false);
        }

        $this->assertSame(TaskStatus::Done, $task->refresh()->status);
    }

    public function test_a_supervisor_does_not_reopen_the_task_of_another_division(): void
    {
        $task = $this->doneTask([], ['division_id' => $this->finance->id]);

        $this->actingAs($this->accounts['supervisor'])
            ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Revisi'])
            ->assertForbidden();
    }

    public function test_reopening_needs_a_reason_the_current_version_and_a_done_task(): void
    {
        $task = $this->doneTask(['staff']);
        $admin = $this->accounts['admin'];

        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason' => 'Alasan membuka kembali tugas wajib diisi.']);
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reopen", ['reason' => 'Revisi'])
            ->assertUnprocessable()->assertJsonValidationErrors(['version']);

        Task::whereKey($task->id)->update(['version' => 4]);
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Revisi'])
            ->assertConflict()->assertJsonPath('current_version', 4);

        $this->assertSame(TaskStatus::Done, $task->refresh()->status);

        $active = $this->doneTask([], ['status' => TaskStatus::InProgress, 'completed_at' => null]);
        $this->actingAs($admin)->postJson("/api/tasks/{$active->id}/reopen", ['version' => 1, 'reason' => 'Revisi'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'Hanya tugas yang sudah selesai yang dapat dibuka kembali.']);
    }

    public function test_a_reopened_task_keeps_its_data_and_goes_through_the_workflow_again(): void
    {
        $task = $this->doneTask(['staff'], ['requires_review' => true]);
        $task->comments()->create(['author_id' => $this->accounts['staff']->id, 'content' => 'Selesai ya', 'client_request_id' => 'c-1']);
        $task->reviews()->create(['reviewer_id' => $this->accounts['admin']->id, 'decision' => 'approve', 'note' => 'OK']);

        $this->actingAs($this->accounts['supervisor'])
            ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Footage kurang'])
            ->assertOk();

        $task->refresh();
        $this->assertSame(TaskStatus::InProgress, $task->status);
        $this->assertNull($task->completed_at);
        $this->assertSame(1, $task->activeAssignments()->count());
        $this->assertSame(1, $task->comments()->count());
        $this->assertSame(1, $task->reviews()->count());

        $activity = $task->activities()->where('action', TaskActivity::REOPENED)->sole();
        $this->assertSame($this->accounts['supervisor']->id, $activity->account_id);
        $this->assertSame('Footage kurang', $activity->changes['reason']['new']);
        // Key JSON `old`/`new` dibandingkan terpisah: MySQL tidak menjamin urutan key.
        $this->assertSame('done', $activity->changes['status']['old']);
        $this->assertSame('in_progress', $activity->changes['status']['new']);
        $this->assertStringContainsString('Alasan: Footage kurang', $activity->description());

        // It must go through Ready Review and On Review again: it cannot jump straight back to Done.
        $this->actingAs($this->accounts['admin'])
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 2, 'status' => 'done'])
            ->assertUnprocessable();
        $this->actingAs($this->accounts['staff'])
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 2, 'status' => 'todo'])
            ->assertUnprocessable();
    }

    public function test_a_reopened_task_keeps_its_pic_and_old_evidence_and_reaches_ready_review_then_on_review_then_done(): void
    {
        $task = $this->doneTask(['staff'], ['requires_review' => true]);
        $task->evidences()->create(['submitter_id' => $this->accounts['staff']->id, 'type' => 'link', 'url' => 'https://example.com/hasil-lama']);

        $this->actingAs($this->accounts['supervisor'])
            ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Perlu revisi'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');

        $task->refresh();
        $this->assertSame(1, $task->activeAssignments()->count(), 'the PIC stays');
        $this->assertSame(1, $task->evidences()->count(), 'the old evidence stays');

        // The old evidence counts, so the PIC may hand it to review without uploading again.
        $this->actingAs($this->accounts['staff'])
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 2, 'status' => 'ready_review'])
            ->assertOk()->assertJsonPath('data.status', 'ready_review');

        // Done is still not reachable from Ready Review: the review has to start first.
        $this->actingAs($this->accounts['admin'])
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 3, 'status' => 'done'])
            ->assertUnprocessable();
        $this->actingAs($this->accounts['admin'])
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 3, 'status' => 'on_review'])
            ->assertOk()->assertJsonPath('data.status', 'on_review');
        $this->actingAs($this->accounts['admin'])
            ->postJson("/api/tasks/{$task->id}/reviews", ['version' => 4, 'decision' => 'approve'])
            ->assertOk()->assertJsonPath('data.status', 'done');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function submissionRoutes(): array
    {
        return ['through the status endpoint' => ['status'], 'through the edit form' => ['update']];
    }

    private function submitToReview(Task $task, string $route, int $version): void
    {
        $staff = $this->actingAs($this->accounts['staff']);

        $route === 'status'
            ? $staff->patchJson("/api/tasks/{$task->id}/status", ['version' => $version, 'status' => 'ready_review'])->assertOk()
            : $staff->patchJson("/api/tasks/{$task->id}", ['version' => $version, 'status' => 'ready_review'])->assertOk();
    }

    #[DataProvider('submissionRoutes')]
    public function test_the_first_submission_after_a_reopen_is_a_normal_one_not_a_resubmission(string $route): void
    {
        $task = $this->doneTask(['staff'], ['requires_review' => true]);
        $task->evidences()->create(['submitter_id' => $this->accounts['staff']->id, 'type' => 'link', 'url' => 'https://example.com/hasil']);
        $task->reviews()->create(['reviewer_id' => $this->accounts['admin']->id, 'decision' => 'approve']);

        $this->actingAs($this->accounts['admin'])
            ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Perlu tambahan'])
            ->assertOk();

        $this->submitToReview($task, $route, 2);

        $this->assertSame(
            $route === 'status' ? TaskActivity::STATUS_CHANGED : TaskActivity::UPDATED,
            $task->activities()->latest('id')->value('action'),
        );
        $this->assertSame(0, $task->activities()->where('action', TaskActivity::RESUBMITTED)->count());

        $notification = $this->accounts['supervisor']->notifications()->where('type', 'task.ready_review')->sole();
        $this->assertFalse($notification->data['resubmitted']);
        $this->assertSame('Tugas siap direview', $notification->data['title']);
    }

    #[DataProvider('submissionRoutes')]
    public function test_a_submission_after_a_revision_request_in_the_reopened_cycle_is_a_resubmission(string $route): void
    {
        $task = $this->doneTask(['staff'], ['requires_review' => true]);
        $task->evidences()->create(['submitter_id' => $this->accounts['staff']->id, 'type' => 'link', 'url' => 'https://example.com/hasil']);

        $admin = $this->accounts['admin'];
        $staff = $this->accounts['staff'];

        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Perlu tambahan'])->assertOk();
        $this->submitToReview($task, 'status', 2);
        $this->actingAs($admin)->patchJson("/api/tasks/{$task->id}/status", ['version' => 3, 'status' => 'on_review'])->assertOk();
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reviews", ['version' => 4, 'decision' => 'revision', 'note' => 'Ulangi'])->assertOk();
        $this->accounts['supervisor']->notifications()->delete();

        $this->submitToReview($task, $route, 5);

        $this->assertSame(TaskActivity::RESUBMITTED, $task->activities()->latest('id')->value('action'));

        $notification = $this->accounts['supervisor']->notifications()->where('type', 'task.ready_review')->sole();
        $this->assertTrue($notification->data['resubmitted']);
        $this->assertSame('Hasil revisi diajukan ulang', $notification->data['title']);
    }

    #[DataProvider('submissionRoutes')]
    public function test_a_reopened_task_without_an_active_pic_asks_for_a_pic_with_a_message_that_fits_its_status(string $route): void
    {
        $task = $this->doneTask([], ['requires_review' => true]);
        $task->evidences()->create(['submitter_id' => $this->accounts['admin']->id, 'type' => 'link', 'url' => 'https://example.com/hasil']);
        $admin = $this->actingAs($this->accounts['admin']);

        $admin->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Perlu tambahan'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.pics', []);

        $request = fn () => $route === 'status'
            ? $this->actingAs($this->accounts['admin'])->patchJson("/api/tasks/{$task->id}/status", ['version' => 2, 'status' => 'ready_review'])
            : $this->actingAs($this->accounts['admin'])->patchJson("/api/tasks/{$task->id}", ['version' => 2, 'status' => 'ready_review']);

        $request()->assertUnprocessable()->assertJsonValidationErrors([
            'pic_ids' => 'Tugas ini belum memiliki PIC aktif. Tetapkan PIC sebelum memindahkan tugas dari On Process.',
        ]);
        $this->assertSame(TaskStatus::InProgress, $task->refresh()->status, 'a rejected move changes nothing');

        // Adding a PIC is the way out: the task is not stuck.
        $this->actingAs($this->accounts['admin'])
            ->patchJson("/api/tasks/{$task->id}/assignment", ['version' => 2, 'pic_ids' => [$this->accounts['staff']->id]])
            ->assertOk();
        $this->actingAs($this->accounts['admin'])
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 3, 'status' => 'ready_review'])
            ->assertOk()->assertJsonPath('data.status', 'ready_review');
    }

    public function test_reopening_an_archived_task_takes_it_out_of_the_archive(): void
    {
        $task = $this->doneTask(['staff'], ['archived_at' => now(), 'archived_by' => $this->accounts['admin']->id]);

        $this->actingAs($this->accounts['admin'])
            ->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Perlu tambahan'])
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);

        $task->refresh();
        $this->assertNull($task->archived_by);
        $this->actingAs($this->accounts['admin'])->getJson('/api/tasks?archived=1')->assertJsonCount(0, 'data');
        $this->actingAs($this->accounts['admin'])->getJson('/api/tasks')->assertJsonCount(1, 'data');
    }

    // Archive and Unarchive

    public function test_the_history_of_archive_and_unarchive_has_no_raw_timestamp(): void
    {
        $task = $this->doneTask(['staff']);
        $admin = $this->accounts['admin'];

        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/archive", ['version' => 1])->assertOk();
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/unarchive", ['version' => 2])->assertOk();

        $descriptions = TaskActivity::where('task_id', $task->id)
            ->whereIn('action', [TaskActivity::ARCHIVED, TaskActivity::UNARCHIVED])
            ->get()
            ->map->description();

        $this->assertSame(['Tugas diarsipkan.', 'Tugas dikeluarkan dari arsip.'], $descriptions->sort()->values()->all());
    }

    public function test_a_done_task_is_archived_and_leaves_the_active_views(): void
    {
        $kept = $this->doneTask(['staff'], ['title' => 'Tetap', 'status' => TaskStatus::InProgress, 'completed_at' => null, 'deadline' => '2026-11-20']);
        $task = $this->doneTask(['staff'], ['title' => 'Diarsipkan', 'deadline' => '2026-11-21', 'start_date' => '2026-11-18']);
        $admin = $this->accounts['admin'];

        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/archive", ['version' => 1])
            ->assertOk()
            ->assertJsonPath('message', 'Tugas berhasil diarsipkan.')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.can_archive', false)
            ->assertJsonPath('data.can_unarchive', true);

        $task->refresh();
        $this->assertNotNull($task->archived_at);
        $this->assertSame($admin->id, $task->archived_by);
        $this->assertSame(TaskStatus::Done, $task->status);

        $staff = $this->accounts['staff'];
        $this->actingAs($staff)->getJson('/api/tasks')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kept->id)
            ->assertJsonPath('meta.status_counts.done', 0);
        $this->actingAs($staff)->getJson('/api/tasks/calendar?month=2026-11')->assertJsonCount(1, 'data.deadlines');
        $this->assertSame(['Tetap'], collect($this->actingAs($staff)->getJson('/api/tasks/schedule?from=2026-11-16&to=2026-11-29')->json('data'))
            ->where('type', 'task')->pluck('title')->all());
        $this->actingAs($staff)->getJson('/api/tasks/monitoring?scope=tasklist')->assertJsonPath('data.metrics.total_tasks', 1);

        // The report still counts it, as finished work, and the task stays readable.
        $this->actingAs($staff)->getJson('/api/tasks/monitoring')->assertJsonPath('data.metrics.total_tasks', 2);
        $this->actingAs($staff)->getJson("/api/tasks/{$task->id}")->assertOk()
            ->assertJsonPath('data.archived_at', $task->archived_at->toIso8601ZuluString())
            ->assertJsonPath('data.can_comment', false)
            ->assertJsonPath('data.editable_fields', []);

        $activity = $task->activities()->where('action', TaskActivity::ARCHIVED)->sole();
        $this->assertSame($admin->id, $activity->account_id);
    }

    public function test_the_archive_list_shows_archived_tasks_within_each_role_scope(): void
    {
        $mine = $this->doneTask(['staff', 'freelance'], ['title' => 'Milik staff', 'archived_at' => now()]);
        $other = $this->doneTask([], ['title' => 'Milik orang lain', 'archived_at' => now()]);
        $notArchived = $this->doneTask(['staff'], ['title' => 'Belum diarsipkan']);

        $ids = fn (string $role) => collect($this->actingAs($this->accounts[$role])->getJson('/api/tasks?archived=1')->assertOk()->json('data'))
            ->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$mine->id, $other->id], $ids('admin'));
        $this->assertEqualsCanonicalizing([$mine->id, $other->id], $ids('supervisor'));
        $this->assertEqualsCanonicalizing([$mine->id, $other->id], $ids('staff'));
        $this->assertEqualsCanonicalizing([$mine->id, $other->id], $ids('freelance'));
        $summaries = collect($this->actingAs($this->accounts['freelance'])->getJson('/api/tasks?archived=1')->json('data'))->keyBy('id');
        $this->assertTrue($summaries[$other->id]['is_summary']);
        $this->assertArrayNotHasKey('is_summary', $summaries[$mine->id]);
        $this->assertNotContains($notArchived->id, $ids('admin'));
        $this->actingAs($this->accounts['staff'])->getJson('/api/tasks?archived=1')->assertJsonPath('meta.status_counts.done', 2);
    }

    public function test_only_admin_manager_and_the_division_supervisor_archive_and_unarchive(): void
    {
        $task = $this->doneTask(['staff', 'freelance']);

        foreach (['staff', 'freelance'] as $role) {
            $this->actingAs($this->accounts[$role])->postJson("/api/tasks/{$task->id}/archive", ['version' => 1])->assertForbidden();
        }

        $other = $this->doneTask([], ['division_id' => $this->finance->id]);
        $this->actingAs($this->accounts['supervisor'])->postJson("/api/tasks/{$other->id}/archive", ['version' => 1])->assertForbidden();

        foreach (['admin', 'manager', 'supervisor'] as $role) {
            $own = $this->doneTask();
            $version = 1;

            $this->actingAs($this->accounts[$role])->postJson("/api/tasks/{$own->id}/archive", ['version' => $version])->assertOk();
            $this->actingAs($this->accounts[$role])->postJson("/api/tasks/{$own->id}/unarchive", ['version' => $version + 1])
                ->assertOk()->assertJsonPath('data.archived_at', null)->assertJsonPath('data.version', 3);
        }

        $archived = $this->doneTask(['staff'], ['archived_at' => now()]);
        foreach (['staff', 'freelance'] as $role) {
            $this->actingAs($this->accounts[$role])->postJson("/api/tasks/{$archived->id}/unarchive", ['version' => 1])->assertForbidden();
        }
    }

    public function test_only_a_done_task_that_is_not_archived_yet_can_be_archived(): void
    {
        $admin = $this->accounts['admin'];
        $working = $this->doneTask([], ['status' => TaskStatus::OnReview, 'completed_at' => null]);
        $archived = $this->doneTask([], ['archived_at' => now()]);
        $done = $this->doneTask();

        $this->actingAs($admin)->postJson("/api/tasks/{$working->id}/archive", ['version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->actingAs($admin)->postJson("/api/tasks/{$archived->id}/archive", ['version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->actingAs($admin)->postJson("/api/tasks/{$done->id}/unarchive", ['version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['archived_at' => 'Tugas ini tidak berada di arsip.']);

        $this->actingAs($admin)->postJson("/api/tasks/{$done->id}/archive", [])->assertUnprocessable()->assertJsonValidationErrors(['version']);
        Task::whereKey($done->id)->update(['version' => 5]);
        $this->actingAs($admin)->postJson("/api/tasks/{$done->id}/archive", ['version' => 1])
            ->assertConflict()->assertJsonPath('current_version', 5);
        $this->assertNull($done->refresh()->archived_at);
    }

    public function test_unarchiving_returns_the_task_to_the_done_list_and_is_logged(): void
    {
        $task = $this->doneTask(['staff'], ['archived_at' => now(), 'archived_by' => $this->accounts['admin']->id]);

        $this->actingAs($this->accounts['manager'])->postJson("/api/tasks/{$task->id}/unarchive", ['version' => 1])->assertOk();

        $task->refresh();
        $this->assertNull($task->archived_at);
        $this->assertNull($task->archived_by);
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'account_id' => $this->accounts['manager']->id, 'action' => TaskActivity::UNARCHIVED]);
        $this->actingAs($this->accounts['staff'])->getJson('/api/tasks')->assertJsonCount(1, 'data')->assertJsonPath('meta.status_counts.done', 1);
    }

    // Bulk archive

    public function test_bulk_archive_archives_every_selected_done_task(): void
    {
        $tasks = [$this->doneTask(['staff']), $this->doneTask(), $this->doneTask(['freelance'])];

        $this->actingAs($this->accounts['admin'])
            ->postJson('/api/tasks/bulk-archive', ['tasks' => collect($tasks)->map(fn (Task $task) => ['id' => $task->id, 'version' => 1])->all()])
            ->assertOk()
            ->assertJsonPath('archived', 3)
            ->assertJsonPath('message', '3 tugas berhasil diarsipkan.');

        foreach ($tasks as $task) {
            $this->assertNotNull($task->refresh()->archived_at);
            $this->assertSame(2, $task->version);
            $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => TaskActivity::ARCHIVED]);
        }
    }

    public function test_bulk_archive_is_all_or_nothing(): void
    {
        $good = $this->doneTask();
        $notDone = $this->doneTask([], ['status' => TaskStatus::Todo, 'completed_at' => null]);
        $foreign = $this->doneTask([], ['division_id' => $this->finance->id]);
        $supervisor = $this->accounts['supervisor'];

        $this->actingAs($supervisor)
            ->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $good->id, 'version' => 1], ['id' => $notDone->id, 'version' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['tasks.1.id']);

        $this->actingAs($supervisor)
            ->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $good->id, 'version' => 1], ['id' => $foreign->id, 'version' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['tasks.1.id']);

        Task::whereKey($good->id)->update(['version' => 3]);
        $this->actingAs($supervisor)
            ->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $good->id, 'version' => 1]]])
            ->assertConflict()->assertJsonPath('current_version', 3);

        $this->actingAs($supervisor)
            ->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => 999999, 'version' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['tasks.0.id']);

        foreach ([$good, $notDone, $foreign] as $task) {
            $this->assertNull($task->refresh()->archived_at);
        }
    }

    public function test_bulk_archive_validates_the_selection_and_refuses_staff(): void
    {
        $task = $this->doneTask(['staff']);
        $admin = $this->accounts['admin'];

        $this->actingAs($admin)->postJson('/api/tasks/bulk-archive', [])->assertUnprocessable()->assertJsonValidationErrors(['tasks']);
        $this->actingAs($admin)->postJson('/api/tasks/bulk-archive', ['tasks' => []])->assertUnprocessable()->assertJsonValidationErrors(['tasks']);
        $this->actingAs($admin)->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $task->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['tasks.0.version']);
        $this->actingAs($admin)->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $task->id, 'version' => 1], ['id' => $task->id, 'version' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['tasks.0.id', 'tasks.1.id']);

        $this->actingAs($this->accounts['staff'])->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $task->id, 'version' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['tasks.0.id']);
        $this->actingAs($this->accounts['freelance'])->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $task->id, 'version' => 1]]])
            ->assertUnprocessable();
        $this->assertNull($task->refresh()->archived_at);
    }

    public function test_a_guest_cannot_use_the_post_completion_endpoints(): void
    {
        $task = $this->doneTask();

        $this->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'x'])->assertUnauthorized();
        $this->postJson("/api/tasks/{$task->id}/archive", ['version' => 1])->assertUnauthorized();
        $this->postJson("/api/tasks/{$task->id}/unarchive", ['version' => 1])->assertUnauthorized();
        $this->postJson('/api/tasks/bulk-archive', ['tasks' => [['id' => $task->id, 'version' => 1]]])->assertUnauthorized();
    }

    // Delete a Done task

    public function test_a_done_task_active_or_archived_is_deleted_with_its_reason_in_the_history(): void
    {
        foreach ([false, true] as $archived) {
            $task = $this->doneTask(['staff'], $archived ? ['archived_at' => now()] : []);

            foreach (['admin', 'manager', 'supervisor'] as $role) {
                $this->actingAs($this->accounts[$role])->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.can_delete', true);
            }

            $this->actingAs($this->accounts['supervisor'])
                ->deleteJson("/api/tasks/{$task->id}", ['version' => 1, 'reason' => 'Tugas ganda'])
                ->assertOk()
                ->assertJsonPath('message', 'Tugas berhasil dihapus.');

            $this->assertSoftDeleted($task);
            $activity = TaskActivity::where('task_id', $task->id)->where('action', TaskActivity::DELETED)->sole();
            $this->assertSame('Tugas ganda', $activity->changes['reason']['new']);
            $this->assertSame($this->accounts['supervisor']->id, Task::withTrashed()->find($task->id)->deleted_by);
        }

        $this->actingAs($this->accounts['admin'])->getJson('/api/tasks?archived=1')->assertJsonCount(0, 'data');
    }

    public function test_every_role_that_deletes_a_done_task_must_give_a_reason(): void
    {
        foreach (['admin', 'manager', 'supervisor'] as $role) {
            $task = $this->doneTask();

            foreach ([[], ['reason' => ''], ['reason' => '  ']] as $extra) {
                $this->actingAs($this->accounts[$role])
                    ->deleteJson("/api/tasks/{$task->id}", ['version' => 1, ...$extra])
                    ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
            }

            $this->assertNotSoftDeleted($task);
        }
    }

    public function test_staff_and_freelance_cannot_delete_a_done_task(): void
    {
        $task = $this->doneTask(['staff', 'freelance']);

        foreach (['staff', 'freelance'] as $role) {
            $this->actingAs($this->accounts[$role])
                ->deleteJson("/api/tasks/{$task->id}", ['version' => 1, 'reason' => 'Mau hapus'])
                ->assertForbidden();
        }

        $this->assertNotSoftDeleted($task);
    }

    public function test_a_task_that_is_not_done_still_deletes_without_a_reason(): void
    {
        $task = $this->doneTask([], ['status' => TaskStatus::Todo, 'completed_at' => null]);

        $this->actingAs($this->accounts['admin'])->deleteJson("/api/tasks/{$task->id}", ['version' => 1])->assertOk();

        $this->assertSoftDeleted($task);
        $this->assertNull(TaskActivity::where('task_id', $task->id)->where('action', TaskActivity::DELETED)->value('changes'));
    }

    // Auto-archive

    public function test_the_scheduler_archives_done_tasks_older_than_the_configured_days_as_the_system(): void
    {
        $old = $this->doneTask(['staff'], ['completed_at' => now()->subDays(31)]);
        $recent = $this->doneTask(['staff'], ['completed_at' => now()->subDays(29)]);
        $working = $this->doneTask([], ['status' => TaskStatus::InProgress, 'completed_at' => null]);
        $already = $this->doneTask([], ['completed_at' => now()->subDays(60), 'archived_at' => now()->subDays(20), 'archived_by' => $this->accounts['admin']->id]);

        $this->artisan('tasks:auto-archive')->assertSuccessful()->expectsOutputToContain('1 tugas Done');

        $old->refresh();
        $this->assertNotNull($old->archived_at);
        $this->assertNull($old->archived_by);
        $this->assertSame(2, $old->version);
        $this->assertNull($recent->refresh()->archived_at);
        $this->assertNull($working->refresh()->archived_at);
        $this->assertSame(1, $already->refresh()->version);

        $activity = $old->activities()->where('action', TaskActivity::AUTO_ARCHIVED)->sole();
        $this->assertNull($activity->account_id);
        $this->assertSame('Tugas diarsipkan otomatis oleh sistem', $activity->actionLabel());

        // A second run has nothing left to do.
        $this->artisan('tasks:auto-archive')->expectsOutputToContain('0 tugas Done');
        $this->assertSame(1, $old->activities()->where('action', TaskActivity::AUTO_ARCHIVED)->count());
    }

    public function test_a_task_taken_out_of_the_archive_by_hand_is_not_auto_archived_again(): void
    {
        $admin = $this->accounts['admin'];
        $task = $this->doneTask(['staff'], ['completed_at' => now()->subDays(40), 'archived_at' => now()->subDays(5), 'archived_by' => $admin->id]);

        // Keluarkan dari arsip -> jalankan arsip otomatis -> tugas tetap ada di daftar aktif.
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/unarchive", ['version' => 1])->assertOk();
        $this->assertNotNull($task->refresh()->unarchived_at);

        $this->artisan('tasks:auto-archive')->expectsOutputToContain('0 tugas Done');

        $task->refresh();
        $this->assertNull($task->archived_at);
        $this->assertSame(2, $task->version);
        $this->assertFalse($task->activities()->where('action', TaskActivity::AUTO_ARCHIVED)->exists());
        $this->actingAs($admin)->getJson('/api/tasks?scope=all_tasks')->assertOk()->assertJsonFragment(['id' => $task->id]);

        // Tetap bisa diarsipkan lagi secara manual, dan dikeluarkan lagi tanpa diarsipkan otomatis.
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/archive", ['version' => 2])->assertOk();
        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/unarchive", ['version' => 3])->assertOk();
        $this->artisan('tasks:auto-archive')->expectsOutputToContain('0 tugas Done');
        $this->assertNull($task->refresh()->archived_at);
    }

    public function test_auto_archive_applies_again_after_a_reopened_task_is_completed_again(): void
    {
        $admin = $this->accounts['admin'];
        $task = $this->doneTask(['staff'], ['completed_at' => now()->subDays(40), 'unarchived_at' => now()->subDays(2)]);

        $this->actingAs($admin)->postJson("/api/tasks/{$task->id}/reopen", ['version' => 1, 'reason' => 'Perlu revisi.'])->assertOk();
        $this->assertNull($task->refresh()->unarchived_at);

        // Selesai lagi 31 hari lalu: aturan 30 hari berlaku dari tanggal selesai yang baru.
        $task->forceFill(['status' => TaskStatus::Done, 'completed_at' => now()->subDays(31)])->save();
        $this->artisan('tasks:auto-archive')->expectsOutputToContain('1 tugas Done');
        $this->assertNotNull($task->refresh()->archived_at);
    }

    public function test_the_number_of_days_can_be_set_and_auto_archive_can_be_switched_off(): void
    {
        $task = $this->doneTask([], ['completed_at' => now()->subDays(10)]);

        config(['tasklist.auto_archive_days' => 0]);
        $this->artisan('tasks:auto-archive')->assertSuccessful()->expectsOutputToContain('nonaktif');
        $this->assertNull($task->refresh()->archived_at);

        $this->artisan('tasks:auto-archive', ['--days' => 7])->assertSuccessful();
        $this->assertNotNull($task->refresh()->archived_at);
    }

    public function test_the_daily_scheduler_runs_auto_archive(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('tasks:auto-archive')->assertSuccessful();
    }

    // Helpers

    /**
     * A Done task of the marketing division, with the given PICs.
     *
     * @param  array<int, string>  $pics
     * @param  array<string, mixed>  $attributes
     */
    private function doneTask(array $pics = [], array $attributes = []): Task
    {
        return Task::factory()
            ->withPics(...array_map(fn (string $key) => $this->accounts[$key], $pics))
            ->create([
                'division_id' => $this->marketing->id,
                'creator_id' => $this->accounts['admin']->id,
                'status' => TaskStatus::Done,
                'completed_at' => now(),
                'requires_review' => false,
                'evidence_required' => false,
                'start_date' => null,
                'deadline' => null,
                ...$attributes,
            ]);
    }

    private function account(string $role, string $username, ?Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division?->id,
            'fullname' => $username,
            'username' => "post.{$username}",
            'password' => 'Password123!',
        ]);
    }
}
