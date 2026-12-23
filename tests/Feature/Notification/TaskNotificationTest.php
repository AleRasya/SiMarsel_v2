<?php

namespace Tests\Feature\Notification;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskComment;
use App\Services\TaskCommentService;
use App\Services\TaskReviewService;
use App\Services\TaskService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class TaskNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Division $seo;

    private Division $mkt;

    private Division $crt;

    private Account $admin;

    private Account $seoManager;

    private Account $mktManager;

    private Account $seoSpv;

    private Account $inactiveSeoSpv;

    private Account $mktSpv;

    private Account $crtSpv;

    private Account $seoEmp;

    private Account $seoEmp2;

    private Account $seoFrl;

    private Account $mktEmp;

    private Account $crtFrl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->travelTo('2026-12-23 09:00:00');
        config(['cache.default' => 'database']);

        $this->seo = Division::create(['code_division' => 'SEO', 'name' => 'SEO']);
        $this->mkt = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->crt = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->admin = $this->account(Role::ADMIN, 'notif.admin', null);
        $this->seoManager = $this->account(Role::MANAGER, 'notif.seo.mgr', $this->seo);
        $this->mktManager = $this->account(Role::MANAGER, 'notif.mkt.mgr', $this->mkt);
        $this->seoSpv = $this->account(Role::SUPERVISOR, 'notif.seo.spv', $this->seo);
        $this->inactiveSeoSpv = $this->account(Role::SUPERVISOR, 'notif.seo.spv.off', $this->seo, false);
        $this->mktSpv = $this->account(Role::SUPERVISOR, 'notif.mkt.spv', $this->mkt);
        $this->crtSpv = $this->account(Role::SUPERVISOR, 'notif.crt.spv', $this->crt);
        $this->seoEmp = $this->account(Role::EMPLOYEE, 'notif.seo.emp1', $this->seo);
        $this->seoEmp2 = $this->account(Role::EMPLOYEE, 'notif.seo.emp2', $this->seo);
        $this->seoFrl = $this->account(Role::FREELANCE, 'notif.seo.frl', $this->seo);
        $this->mktEmp = $this->account(Role::EMPLOYEE, 'notif.mkt.emp', $this->mkt);
        $this->crtFrl = $this->account(Role::FREELANCE, 'notif.crt.frl', $this->crt);
    }

    public function test_create_notifies_initial_pics(): void
    {
        $response = $this->actingAs($this->seoSpv)
            ->postJson('/api/tasks', [
                'title' => 'Artikel Panduan SEO',
                'division_id' => $this->seo->id,
                'status' => TaskStatus::Todo->value,
                'pic_ids' => [$this->seoEmp->id, $this->seoFrl->id, $this->seoSpv->id],
            ])
            ->assertCreated();

        $taskId = $response->json('data.id');

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(0, $this->seoSpv->notifications()->count());

        foreach ([$this->seoEmp, $this->seoFrl] as $recipient) {
            $notification = $recipient->notifications()->sole();
            $this->assertSame('task.assigned', $notification->type);
            $this->assertSame('action', $notification->data['severity']);
            $this->assertSame('task', $notification->data['module']);
            $this->assertSame("/tasks?task={$taskId}", $notification->data['action_url']);
            $this->assertSame([
                'id' => $this->seoSpv->id,
                'name' => $this->seoSpv->fullname,
            ], $notification->data['actor']);
        }
    }

    public function test_assign_notifies_added_only(): void
    {
        $task = $this->task([], [$this->seoEmp, $this->seoEmp2]);

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}/assignment", [
                'version' => 1,
                'pic_ids' => [$this->seoEmp2->id, $this->seoFrl->id],
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(0, $this->seoEmp2->notifications()->count());
        $this->assertSame(0, $this->seoSpv->notifications()->count());

        $assigned = $this->seoFrl->notifications()->sole();
        $this->assertSame('task.assigned', $assigned->type);
        $this->assertSame('action', $assigned->data['severity']);
        $this->assertSame("/tasks?task={$task->id}", $assigned->data['action_url']);

        $unassigned = $this->seoEmp->notifications()->sole();
        $this->assertSame('task.unassigned', $unassigned->type);
        $this->assertSame('info', $unassigned->data['severity']);
        $this->assertNull($unassigned->data['action_url']);
    }

    public function test_freelance_unassigned_has_null_url_cannot_open_task_and_deleted_task_returns_404(): void
    {
        $task = $this->task([], [$this->seoEmp, $this->seoFrl]);

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}/assignment", [
                'version' => 1,
                'pic_ids' => [$this->seoEmp->id],
            ])
            ->assertOk();

        $unassigned = $this->seoFrl->notifications()->where('type', 'task.unassigned')->sole();
        $this->assertNull($unassigned->data['action_url']);
        $this->assertSame('info', $unassigned->data['severity']);

        $this->actingAs($this->seoFrl)->getJson("/api/tasks/{$task->id}")->assertForbidden();

        $this->actingAs($this->seoSpv)
            ->deleteJson("/api/tasks/{$task->id}", ['version' => 2])
            ->assertOk();

        $this->actingAs($this->seoEmp)->getJson("/api/tasks/{$task->id}")->assertNotFound();
    }

    public function test_forward_division_without_pic_change_sends_no_notification(): void
    {
        $task = $this->task([], [$this->seoEmp]);

        $this->actingAs($this->admin)
            ->patchJson("/api/tasks/{$task->id}/assignment", [
                'version' => 1,
                'division_id' => $this->mkt->id,
                'pic_ids' => [$this->seoEmp->id],
            ])
            ->assertOk();

        $this->assertSame($this->mkt->id, $task->fresh()->division_id);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_ready_review_via_change_status(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp, $this->seoEmp2]);
        $task->collaboratingDivisions()->attach($this->mkt->id, ['added_by' => $this->admin->id]);

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$task->id}/status", [
                'version' => 1,
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);

        $notification = $this->seoSpv->notifications()->sole();
        $this->assertSame('task.ready_review', $notification->type);
        $this->assertSame('action', $notification->data['severity']);
        $this->assertFalse($notification->data['resubmitted']);
        $this->assertSame('Tugas siap direview', $notification->data['title']);
        $this->assertSame("/tasks?task={$task->id}", $notification->data['action_url']);
        $this->assertSame([
            'id' => $this->seoEmp->id,
            'name' => $this->seoEmp->fullname,
        ], $notification->data['actor']);

        foreach ([$this->inactiveSeoSpv, $this->seoManager, $this->mktManager, $this->admin, $this->mktSpv, $this->crtSpv, $this->seoEmp, $this->seoEmp2] as $excluded) {
            $this->assertSame(0, $excluded->notifications()->count());
        }
    }

    public function test_ready_review_via_update(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp, $this->seoEmp2]);
        $task->collaboratingDivisions()->attach($this->mkt->id, ['added_by' => $this->admin->id]);

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$task->id}", [
                'version' => 1,
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $notification = $this->seoSpv->notifications()->sole();
        $this->assertSame('task.ready_review', $notification->type);
        $this->assertFalse($notification->data['resubmitted']);
        $this->assertSame('action', $notification->data['severity']);

        foreach ([$this->inactiveSeoSpv, $this->seoManager, $this->mktManager, $this->admin, $this->mktSpv, $this->crtSpv, $this->seoEmp, $this->seoEmp2] as $excluded) {
            $this->assertSame(0, $excluded->notifications()->count());
        }

        // Updating another field while status stays ready_review must not re-send task.ready_review.
        $this->actingAs($this->admin)
            ->patchJson("/api/tasks/{$task->id}", [
                'version' => 2,
                'title' => 'Judul Diperbarui',
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_resubmission_flag(): void
    {
        $viaStatusTask = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp]);
        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$viaStatusTask->id}/reviews", [
                'version' => 1,
                'decision' => 'revision',
                'note' => 'Perbaiki intro',
            ])
            ->assertOk();

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$viaStatusTask->id}/status", ['version' => 2, 'status' => TaskStatus::Todo->value])
            ->assertOk();
        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$viaStatusTask->id}/status", ['version' => 3, 'status' => TaskStatus::InProgress->value])
            ->assertOk();
        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$viaStatusTask->id}/status", ['version' => 4, 'status' => TaskStatus::ReadyReview->value])
            ->assertOk();

        $statusNotif = $this->seoSpv->notifications()->sole();
        $this->assertSame('task.ready_review', $statusNotif->type);
        $this->assertTrue($statusNotif->data['resubmitted']);
        $this->assertSame('Hasil revisi diajukan ulang', $statusNotif->data['title']);

        $viaUpdateTask = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp]);
        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$viaUpdateTask->id}/reviews", [
                'version' => 1,
                'decision' => 'revision',
                'note' => 'Perbaiki subjudul',
            ])
            ->assertOk();

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$viaUpdateTask->id}/status", ['version' => 2, 'status' => TaskStatus::Todo->value])
            ->assertOk();
        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$viaUpdateTask->id}/status", ['version' => 3, 'status' => TaskStatus::InProgress->value])
            ->assertOk();

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$viaUpdateTask->id}", [
                'version' => 4,
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertOk();

        $updateNotif = $this->seoSpv->notifications()->sole();
        $this->assertSame('task.ready_review', $updateNotif->type);
        $this->assertTrue($updateNotif->data['resubmitted']);
        $this->assertSame('Hasil revisi diajukan ulang', $updateNotif->data['title']);
    }

    public function test_manager_pic_submitting_ready_review_notifies_spv_and_no_manager(): void
    {
        $seoManager2 = $this->account(Role::MANAGER, 'notif.seo.mgr2', $this->seo);
        $task = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoManager]);

        $this->actingAs($this->seoManager)
            ->patchJson("/api/tasks/{$task->id}/status", [
                'version' => 1,
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('task.ready_review', $this->seoSpv->notifications()->sole()->type);
        $this->assertSame(0, $this->seoManager->notifications()->count());
        $this->assertSame(0, $seoManager2->notifications()->count());
        $this->assertSame(0, $this->mktManager->notifications()->count());
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_revision_notifies_pics_with_note(): void
    {
        $task = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp, $this->seoFrl]);
        $note = 'Revisi: '.str_repeat('R', 192);

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$task->id}/reviews", [
                'version' => 1,
                'decision' => 'revision',
                'note' => $note,
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(0, $this->seoSpv->notifications()->count());

        foreach ([$this->seoEmp, $this->seoFrl] as $pic) {
            $notification = $pic->notifications()->sole();
            $this->assertSame('task.revision_requested', $notification->type);
            $this->assertSame('action', $notification->data['severity']);
            $this->assertSame(120, mb_strlen($notification->data['body']));
            $this->assertSame(substr($note, 0, 120), $notification->data['body']);
            $this->assertSame("/tasks?task={$task->id}", $notification->data['action_url']);
        }
    }

    public function test_approve_notifies_pics(): void
    {
        $task = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp, $this->seoFrl]);

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$task->id}/reviews", [
                'version' => 1,
                'decision' => 'approve',
                'note' => 'Bagus.',
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(0, $this->seoSpv->notifications()->count());

        foreach ([$this->seoEmp, $this->seoFrl] as $pic) {
            $notification = $pic->notifications()->sole();
            $this->assertSame('task.approved', $notification->type);
            $this->assertSame('info', $notification->data['severity']);
            $this->assertSame('Bagus.', $notification->data['body']);
            $this->assertSame("/tasks?task={$task->id}", $notification->data['action_url']);
        }
    }

    public function test_released_pic_before_decide_gets_no_review_notification(): void
    {
        $approveTask = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp, $this->seoEmp2]);

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$approveTask->id}/assignment", ['version' => 1, 'pic_ids' => [$this->seoEmp->id]])
            ->assertOk();
        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$approveTask->id}/status", ['version' => 2, 'status' => TaskStatus::ReadyReview->value])
            ->assertOk();
        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$approveTask->id}/status", ['version' => 3, 'status' => TaskStatus::OnReview->value])
            ->assertOk();

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$approveTask->id}/reviews", ['version' => 4, 'decision' => 'approve'])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('task.approved', $this->seoEmp->notifications()->sole()->type);
        $this->assertSame(0, $this->seoEmp2->notifications()->count());

        $revisionTask = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp, $this->seoEmp2]);

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$revisionTask->id}/assignment", ['version' => 1, 'pic_ids' => [$this->seoEmp->id]])
            ->assertOk();
        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$revisionTask->id}/status", ['version' => 2, 'status' => TaskStatus::ReadyReview->value])
            ->assertOk();
        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$revisionTask->id}/status", ['version' => 3, 'status' => TaskStatus::OnReview->value])
            ->assertOk();

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$revisionTask->id}/reviews", ['version' => 4, 'decision' => 'revision', 'note' => 'Lengkapi data'])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('task.revision_requested', $this->seoEmp->notifications()->sole()->type);
        $this->assertSame(0, $this->seoEmp2->notifications()->count());
    }

    public function test_comment_recipients(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'creator_id' => $this->admin->id], [$this->seoEmp, $this->seoEmp2]);
        $task->collaboratingDivisions()->attach($this->mkt->id, ['added_by' => $this->admin->id]);

        $this->actingAs($this->seoEmp)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Draft artikel sudah naik.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated();

        $this->assertDatabaseCount('notifications', 3);

        foreach ([$this->seoEmp2, $this->admin, $this->seoSpv] as $recipient) {
            $notification = $recipient->notifications()->sole();
            $this->assertSame('task.commented', $notification->type);
            $this->assertSame('info', $notification->data['severity']);
            $this->assertSame('Draft artikel sudah naik.', $notification->data['body']);
        }

        foreach ([$this->seoEmp, $this->mktSpv, $this->inactiveSeoSpv, $this->seoManager] as $excluded) {
            $this->assertSame(0, $excluded->notifications()->count());
        }

        // Deduplicate when task creator is also the division supervisor.
        DatabaseNotification::query()->delete();
        $spvOwnedTask = $this->task(['status' => TaskStatus::InProgress, 'creator_id' => $this->seoSpv->id], [$this->seoEmp]);

        $this->actingAs($this->seoEmp)
            ->postJson("/api/tasks/{$spvOwnedTask->id}/comments", [
                'content' => 'Siap dicek.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(1, $this->seoSpv->notifications()->count());
    }

    public function test_reply_recipients(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'creator_id' => $this->admin->id], [$this->seoEmp, $this->seoFrl]);

        $rootId = $this->actingAs($this->seoEmp)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Mohon arahannya.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated()
            ->json('data.id');

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Silakan pakai outline baru.',
                'parent_comment_id' => $rootId,
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame('info', $this->seoEmp->notifications()->sole()->data['severity']);
        $this->assertSame(1, $this->seoFrl->notifications()->count());
        $this->assertSame(0, $this->seoSpv->notifications()->count());
        $this->assertSame(0, $this->admin->notifications()->count());

        // Replying to a non-PIC root author notifies the parent author plus active PICs once per account.
        $adminRootId = $this->actingAs($this->admin)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Pastikan CTA jelas.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated()
            ->json('data.id');

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Dicatat, Pak.',
                'parent_comment_id' => $adminRootId,
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated();

        $this->assertDatabaseCount('notifications', 3);
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(1, $this->seoEmp->notifications()->count());
        $this->assertSame(1, $this->seoFrl->notifications()->count());
        $this->assertSame(0, $this->seoSpv->notifications()->count());
    }

    public function test_replay_same_client_request_id_no_notif(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'creator_id' => $this->admin->id], [$this->seoEmp, $this->seoFrl]);
        $requestId = (string) Str::uuid();

        $this->actingAs($this->seoEmp)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Update awal.',
                'client_request_id' => $requestId,
            ])
            ->assertCreated();

        $this->assertDatabaseCount('notifications', 3);

        $this->actingAs($this->seoEmp)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Update awal.',
                'client_request_id' => $requestId,
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 3);

        $raceRequestId = (string) Str::uuid();
        TaskComment::creating(function (): void {
            throw new UniqueConstraintViolationException('sqlite', 'insert', [], new PDOException('UNIQUE constraint failed'));
        });

        try {
            $this->expectException(ValidationException::class);
            app(TaskCommentService::class)->store($task, $this->seoEmp, [
                'content' => 'Race comment.',
                'client_request_id' => $raceRequestId,
            ]);
        } finally {
            TaskComment::flushEventListeners();
            $this->assertDatabaseCount('notifications', 3);
        }
    }

    public function test_version_conflict_no_notif(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp]);
        $task->forceFill(['version' => 2])->save();

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}", ['version' => 1, 'title' => 'Judul konflik'])
            ->assertStatus(409);

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 1, 'status' => TaskStatus::ReadyReview->value])
            ->assertStatus(409);

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}/assignment", ['version' => 1, 'pic_ids' => [$this->seoEmp->id, $this->seoFrl->id]])
            ->assertStatus(409);

        $reviewTask = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp]);
        $reviewTask->forceFill(['version' => 2])->save();

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$reviewTask->id}/reviews", ['version' => 1, 'decision' => 'approve'])
            ->assertStatus(409);

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_noop_update_no_notif(): void
    {
        $task = $this->task([
            'title' => 'Artikel SEO',
            'priority' => TaskPriority::Medium,
            'status' => TaskStatus::ReadyReview,
            'requires_review' => true,
        ], [$this->seoEmp]);

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}", [
                'version' => 1,
                'title' => 'Artikel SEO',
                'priority' => TaskPriority::Medium->value,
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertOk();

        $this->assertSame(1, $task->fresh()->version);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('task_activities', 0);
    }

    public function test_validation_failure_no_notif(): void
    {
        $task = $this->task([
            'status' => TaskStatus::InProgress,
            'requires_review' => true,
            'evidence_required' => true,
        ], [$this->seoEmp]);

        $this->actingAs($this->seoEmp)
            ->patchJson("/api/tasks/{$task->id}/status", [
                'version' => 1,
                'status' => TaskStatus::ReadyReview->value,
            ])
            ->assertUnprocessable();

        $this->actingAs($this->seoSpv)
            ->postJson('/api/tasks', [
                'title' => '',
                'division_id' => $this->seo->id,
                'status' => TaskStatus::Todo->value,
                'pic_ids' => [$this->seoEmp->id],
            ])
            ->assertUnprocessable();

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}/assignment", [
                'version' => 1,
                'pic_ids' => [$this->seoEmp->id],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_payload_carries_category_and_platform(): void
    {
        $category = TaskCategory::create([
            'name' => 'SEO - Artikel',
            'requires_review' => true,
            'evidence_required' => false,
        ]);
        $platform = Platform::create(['slug' => 'jadiasn', 'name' => 'JadiASN']);

        $response = $this->actingAs($this->seoSpv)
            ->postJson('/api/tasks', [
                'title' => 'Panduan Lengkap Pendaftaran CPNS 2026',
                'division_id' => $this->seo->id,
                'category_id' => $category->id,
                'platform_id' => $platform->id,
                'status' => TaskStatus::Todo->value,
                'pic_ids' => [$this->seoEmp->id],
            ])
            ->assertCreated();

        $taskId = $response->json('data.id');
        $notification = $this->seoEmp->notifications()->sole();

        $this->assertSame(1, $notification->data['schema_version']);
        $this->assertSame('task', $notification->data['module']);
        $this->assertSame('action', $notification->data['severity']);
        $this->assertSame("/tasks?task={$taskId}", $notification->data['action_url']);
        $this->assertSame([
            'id' => $this->seoSpv->id,
            'name' => $this->seoSpv->fullname,
        ], $notification->data['actor']);
        $this->assertSame([
            'type' => 'task',
            'id' => $taskId,
            'label' => 'Panduan Lengkap Pendaftaran CPNS 2026',
            'division_name' => 'SEO',
            'category_name' => 'SEO - Artikel',
            'platform_name' => 'JadiASN',
        ], $notification->data['subject']);
    }

    public function test_payload_without_category_and_platform_sets_null_fields(): void
    {
        $this->actingAs($this->seoSpv)
            ->postJson('/api/tasks', [
                'title' => 'Tugas Tanpa Kategori',
                'division_id' => $this->seo->id,
                'category_id' => null,
                'platform_id' => null,
                'status' => TaskStatus::Todo->value,
                'pic_ids' => [$this->seoEmp->id],
            ])
            ->assertCreated();

        $subject = $this->seoEmp->notifications()->sole()->data['subject'];
        $this->assertSame('SEO', $subject['division_name']);
        $this->assertNull($subject['category_name']);
        $this->assertNull($subject['platform_name']);
    }

    public function test_inactive_pic_excluded_on_assign_and_events(): void
    {
        $inactivePic = $this->account(Role::EMPLOYEE, 'notif.seo.inactive', $this->seo, false);
        $assignTask = $this->task(['status' => TaskStatus::InProgress], [$this->seoEmp]);

        app(TaskService::class)->assign($this->seoSpv, $assignTask, [
            'version' => 1,
            'pic_ids' => [$this->seoEmp->id, $inactivePic->id],
        ]);

        $this->assertSame(0, $inactivePic->notifications()->count());
        $this->assertDatabaseCount('notifications', 0);

        $reviewTask = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp, $this->seoEmp2]);
        Account::whereKey($this->seoEmp2->id)->update(['is_active' => false]);

        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$reviewTask->id}/reviews", [
                'version' => 1,
                'decision' => 'approve',
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(1, $this->seoEmp->notifications()->count());
        $this->assertSame(0, $this->seoEmp2->notifications()->count());
    }

    public function test_cross_division_pic_receives_pic_events_and_collaborator_spv_excluded(): void
    {
        $created = $this->actingAs($this->admin)
            ->postJson('/api/tasks', [
                'title' => 'Kolaborasi Lintas Divisi',
                'division_id' => $this->seo->id,
                'status' => TaskStatus::Todo->value,
                'requires_review' => true,
                'evidence_required' => false,
                'pic_ids' => [$this->mktEmp->id, $this->crtFrl->id],
            ])
            ->assertCreated();

        $task = Task::findOrFail($created->json('data.id'));
        $task->collaboratingDivisions()->attach($this->mkt->id, ['added_by' => $this->admin->id]);

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame('task.assigned', $this->mktEmp->notifications()->sole()->type);
        $this->assertSame('task.assigned', $this->crtFrl->notifications()->sole()->type);
        $this->assertSame(0, $this->mktSpv->notifications()->count());
        $this->assertSame(0, $this->crtSpv->notifications()->count());

        DatabaseNotification::query()->delete();

        $this->actingAs($this->mktEmp)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 1, 'status' => TaskStatus::InProgress->value])
            ->assertOk();
        $this->actingAs($this->mktEmp)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 2, 'status' => TaskStatus::ReadyReview->value])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('task.ready_review', $this->seoSpv->notifications()->sole()->type);
        $this->assertSame(0, $this->mktSpv->notifications()->count());
        $this->assertSame(0, $this->crtSpv->notifications()->count());

        DatabaseNotification::query()->delete();

        $this->actingAs($this->mktEmp)
            ->postJson("/api/tasks/{$task->id}/comments", [
                'content' => 'Catatan lintas divisi.',
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated();

        $this->assertDatabaseCount('notifications', 3);
        $this->assertSame('task.commented', $this->crtFrl->notifications()->sole()->type);
        $this->assertSame('task.commented', $this->seoSpv->notifications()->sole()->type);
        $this->assertSame('task.commented', $this->admin->notifications()->sole()->type);
        $this->assertSame(0, $this->mktSpv->notifications()->count());
        $this->assertSame(0, $this->crtSpv->notifications()->count());

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 3, 'status' => TaskStatus::OnReview->value])
            ->assertOk();
        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$task->id}/reviews", ['version' => 4, 'decision' => 'revision', 'note' => 'Perbaiki CTA'])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame('task.revision_requested', $this->mktEmp->notifications()->sole()->type);
        $this->assertSame('task.revision_requested', $this->crtFrl->notifications()->sole()->type);

        DatabaseNotification::query()->delete();

        $this->actingAs($this->mktEmp)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 5, 'status' => TaskStatus::Todo->value])
            ->assertOk();
        $this->actingAs($this->mktEmp)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 6, 'status' => TaskStatus::InProgress->value])
            ->assertOk();
        $this->actingAs($this->mktEmp)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 7, 'status' => TaskStatus::ReadyReview->value])
            ->assertOk();

        DatabaseNotification::query()->delete();

        $this->actingAs($this->seoSpv)
            ->patchJson("/api/tasks/{$task->id}/status", ['version' => 8, 'status' => TaskStatus::OnReview->value])
            ->assertOk();
        $this->actingAs($this->seoSpv)
            ->postJson("/api/tasks/{$task->id}/reviews", ['version' => 9, 'decision' => 'approve'])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame('task.approved', $this->mktEmp->notifications()->sole()->type);
        $this->assertSame('info', $this->mktEmp->notifications()->sole()->data['severity']);
        $this->assertSame('task.approved', $this->crtFrl->notifications()->sole()->type);
        $this->assertSame('info', $this->crtFrl->notifications()->sole()->data['severity']);

        DatabaseNotification::query()->delete();

        $unassignTask = $this->task(['status' => TaskStatus::InProgress], [$this->mktEmp, $this->crtFrl]);
        $this->actingAs($this->admin)
            ->patchJson("/api/tasks/{$unassignTask->id}/assignment", [
                'version' => 1,
                'pic_ids' => [$this->mktEmp->id],
            ])
            ->assertOk();

        $this->assertDatabaseCount('notifications', 1);
        $unassigned = $this->crtFrl->notifications()->sole();
        $this->assertSame('task.unassigned', $unassigned->type);
        $this->assertNull($unassigned->data['action_url']);
    }

    public function test_rollback_per_task_event_writes_nothing(): void
    {
        $assignTask = $this->task(['status' => TaskStatus::InProgress], [$this->seoEmp]);
        $statusTask = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp]);
        $updateTask = $this->task(['status' => TaskStatus::InProgress, 'requires_review' => true], [$this->seoEmp]);
        $revisionTask = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp]);
        $approveTask = $this->task(['status' => TaskStatus::OnReview, 'requires_review' => true], [$this->seoEmp]);
        $commentTask = $this->task(['status' => TaskStatus::InProgress], [$this->seoEmp]);

        $scenarios = [
            'create' => fn () => app(TaskService::class)->create($this->seoSpv, [
                'title' => 'Rollback Create',
                'division_id' => $this->seo->id,
                'status' => TaskStatus::Todo->value,
                'pic_ids' => [$this->seoEmp->id],
            ]),
            'assign' => fn () => app(TaskService::class)->assign($this->seoSpv, $assignTask, [
                'version' => 1,
                'pic_ids' => [$this->seoFrl->id],
            ]),
            'changeStatus' => fn () => app(TaskService::class)->changeStatus($this->seoEmp, $statusTask, [
                'version' => 1,
                'status' => TaskStatus::ReadyReview->value,
            ]),
            'update' => fn () => app(TaskService::class)->update($this->seoEmp, $updateTask, [
                'version' => 1,
                'status' => TaskStatus::ReadyReview->value,
            ]),
            'revision' => fn () => app(TaskReviewService::class)->decide($this->seoSpv, $revisionTask, [
                'version' => 1,
                'decision' => 'revision',
                'note' => 'Rollback revisi',
            ]),
            'approve' => fn () => app(TaskReviewService::class)->decide($this->seoSpv, $approveTask, [
                'version' => 1,
                'decision' => 'approve',
            ]),
            'comment' => fn () => app(TaskCommentService::class)->store($commentTask, $this->seoEmp, [
                'content' => 'Rollback komentar',
                'client_request_id' => (string) Str::uuid(),
            ]),
        ];

        foreach ($scenarios as $name => $action) {
            $reachedRollback = false;

            try {
                DB::transaction(function () use ($action, &$reachedRollback): void {
                    $action();
                    $reachedRollback = true;
                    throw new RuntimeException('force rollback');
                });
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'force rollback') {
                    throw $exception;
                }
            }

            $this->assertTrue($reachedRollback, "Scenario {$name} did not reach rollback.");
            $this->assertSame(0, DatabaseNotification::count(), "Scenario {$name} leaked notifications on rollback.");
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, Account>  $pics
     */
    private function task(array $attributes = [], array $pics = []): Task
    {
        return Task::factory()
            ->withPics(...$pics)
            ->create([
                'division_id' => $this->seo->id,
                'creator_id' => $this->seoSpv->id,
                'status' => TaskStatus::InProgress,
                'requires_review' => true,
                'evidence_required' => false,
                'start_date' => null,
                'deadline' => null,
                ...$attributes,
            ]);
    }

    private function account(string $role, string $username, ?Division $division, bool $active = true): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division?->id,
            'fullname' => $username,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => $active,
        ]);
    }
}
