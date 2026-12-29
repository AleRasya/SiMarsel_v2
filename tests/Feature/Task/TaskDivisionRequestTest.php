<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Services\NotificationService;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TaskDivisionRequestTest extends TestCase
{
    use RefreshDatabase;

    private Division $own;

    private Division $other;

    private Account $admin;

    private Account $manager;

    private Account $supervisor;

    private Account $otherSupervisor;

    private Account $staff;

    private Account $outsider;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DivisionSeeder::class, RoleSeeder::class, PermissionSeeder::class, TaskCategorySeeder::class]);
        $this->own = Division::where('code_division', 'MKT')->firstOrFail();
        $this->other = Division::where('code_division', 'CRT')->firstOrFail();
        $this->admin = $this->account(Role::ADMIN, $this->own);
        $this->manager = $this->account(Role::MANAGER, $this->own);
        $this->supervisor = $this->account(Role::SUPERVISOR, $this->own);
        $this->otherSupervisor = $this->account(Role::SUPERVISOR, $this->other);
        $this->staff = $this->account(Role::EMPLOYEE, $this->own);
        $this->outsider = $this->account(Role::EMPLOYEE, $this->other);
        $this->task = Task::factory()->withPics($this->staff)->create(['division_id' => $this->own->id, 'status' => TaskStatus::Todo]);
    }

    public function test_a_cross_division_pic_request_changes_nothing_until_the_destination_supervisor_approves(): void
    {
        $id = $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->outsider->id])
            ->assertCreated()
            ->assertJsonPath('data.requests.0.status', 'pending')
            ->assertJsonPath('data.requests.0.can_decide', false)
            ->json('data.requests.0.id');
        $this->assertFalse($this->task->fresh()->assignedTo($this->outsider));

        // Neither the requester nor a Staff account decides.
        $this->decide($this->supervisor, $id, 'approve')->assertForbidden();
        $this->decide($this->outsider, $id, 'approve')->assertForbidden();

        $this->decide($this->otherSupervisor, $id, 'approve')->assertOk()->assertJsonPath('data.requests.0.status', 'approved');

        $this->assertTrue($this->task->fresh()->assignedTo($this->outsider));
        $this->assertTrue($this->task->fresh()->assignedTo($this->staff));
        $this->assertSame($this->own->id, $this->task->fresh()->division_id);
        $this->decide($this->manager, $id, 'approve')->assertUnprocessable();
    }

    public function test_a_forward_moves_ownership_only_when_approved_and_keeps_the_pics(): void
    {
        $rejected = $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])->assertCreated()->json('data.requests.0.id');
        $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])->assertUnprocessable();
        $this->decide($this->admin, $rejected, 'reject')->assertOk();
        $this->assertSame($this->own->id, $this->task->fresh()->division_id);

        $id = $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])->assertCreated()->json('data.requests.0.id');
        $this->decide($this->manager, $id, 'approve')->assertOk();

        $this->assertSame($this->other->id, $this->task->fresh()->division_id);
        $this->assertTrue($this->task->fresh()->assignedTo($this->staff));
        $this->assertFalse($this->task->fresh()->managedBy($this->supervisor));
        $this->assertTrue($this->task->fresh()->managedBy($this->otherSupervisor));
    }

    public function test_only_a_supervisor_of_the_task_files_a_request_and_invalid_targets_are_refused(): void
    {
        $body = ['type' => 'forward', 'division_id' => $this->other->id];

        $this->submit($this->staff, $body)->assertForbidden();
        $this->submit($this->otherSupervisor, $body)->assertForbidden();
        // Admin and Managers move and assign directly.
        $this->submit($this->manager, $body)->assertForbidden();

        $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->own->id])->assertJsonValidationErrors('division_id');
        $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->manager->id])->assertJsonValidationErrors('account_id');
        $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->staff->id])->assertJsonValidationErrors('account_id');
    }

    public function test_a_request_of_a_task_that_already_moved_cannot_be_approved(): void
    {
        $id = $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->outsider->id])->json('data.requests.0.id');
        $this->task->forceFill(['division_id' => $this->other->id])->save();

        $this->decide($this->otherSupervisor, $id, 'approve')->assertJsonValidationErrors('decision');
        $this->assertFalse($this->task->fresh()->assignedTo($this->outsider));
    }

    public function test_moving_the_task_cancels_its_pending_requests(): void
    {
        $old = $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])->json('data.requests.0.id');

        foreach ([$this->other, $this->own] as $destination) {
            $this->actingAs($this->admin)->patchJson("/api/tasks/{$this->task->id}/assignment", [
                'version' => $this->task->fresh()->version, 'pic_ids' => [$this->staff->id], 'division_id' => $destination->id,
            ])->assertOk();
        }

        // Back in its first division, the old request stays void and does not block a new one.
        $this->decide($this->otherSupervisor, $old, 'approve')->assertJsonValidationErrors('decision');
        $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])
            ->assertCreated()
            ->assertJsonPath('data.requests.1.status_label', 'Dibatalkan');
    }

    public function test_a_request_of_a_requester_who_lost_the_right_cannot_be_approved(): void
    {
        $id = $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])->json('data.requests.0.id');
        $this->supervisor->forceFill(['is_active' => false])->save();

        $this->decide($this->otherSupervisor, $id, 'approve')->assertJsonValidationErrors('decision');
        $this->assertSame($this->own->id, $this->task->fresh()->division_id);
        $this->decide($this->otherSupervisor, $id, 'reject')->assertOk();
    }

    public function test_the_list_does_not_query_each_task_under_review(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->manager->fresh())->getJson('/api/tasks')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->task->forceFill(['status' => TaskStatus::OnReview])->save();
        $one = $count();
        Task::factory()->count(5)->withPics($this->staff)->create(['division_id' => $this->own->id, 'status' => TaskStatus::OnReview]);

        $this->assertSame($one, $count());
    }

    public function test_an_approved_pic_is_notified_of_the_assignment(): void
    {
        config(['notifications.enabled' => true]);
        $id = $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->outsider->id])->json('data.requests.0.id');
        $this->decide($this->otherSupervisor, $id, 'approve')->assertOk();

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->outsider->id, 'type' => 'task.assigned']);
    }

    public function test_a_notification_to_an_account_that_only_sees_the_summary_carries_no_detail(): void
    {
        config(['notifications.enabled' => true]);
        $freelance = $this->account(Role::FREELANCE, $this->own);
        $category = TaskCategory::where('code', 'desain')->firstOrFail();
        $this->task->forceFill(['category_id' => $category->id])->save();

        app(NotificationService::class)->send(
            [$freelance->id, $this->staff->id],
            'task.commented',
            app(NotificationService::class)->taskPayload($this->task, 'Komentar baru', 'Isi rahasia'),
        );

        $data = fn (Account $account) => json_decode(DB::table('notifications')->where('notifiable_id', $account->id)->value('data'), true);
        $this->assertNull($data($freelance)['body']);
        $this->assertArrayNotHasKey('category_name', $data($freelance)['subject']);
        $this->assertSame('Isi rahasia', $data($this->staff)['body']);
    }

    public function test_an_old_notification_hides_its_detail_once_the_account_only_sees_the_summary(): void
    {
        config(['notifications.enabled' => true]);
        $freelance = $this->account(Role::FREELANCE, $this->own);
        $this->task->forceFill(['category_id' => TaskCategory::where('code', 'desain')->value('id')])->save();
        $assignment = $this->task->assignments()->create(['account_id' => $freelance->id, 'assigned_by' => $this->admin->id, 'assigned_at' => now()]);
        app(NotificationService::class)->send(
            [$freelance->id],
            'task.commented',
            app(NotificationService::class)->taskPayload($this->task, 'Komentar baru', 'Isi rahasia'),
        );
        $list = fn () => $this->actingAs($freelance->fresh())->getJson('/api/notifications')->assertOk();
        $list()->assertJsonPath('data.0.data.body', 'Isi rahasia');

        $assignment->update(['unassigned_by' => $this->admin->id, 'unassigned_at' => now()]);

        $list()->assertJsonPath('data.0.data.body', null)
            ->assertJsonPath('data.0.data.subject.label', $this->task->title)
            ->assertJsonMissingPath('data.0.data.subject.category_name')
            ->assertJsonMissingPath('data.0.data.subject.platform_name');
    }

    public function test_a_pic_request_is_void_once_the_candidate_changes_division(): void
    {
        $body = ['type' => 'pic', 'account_id' => $this->outsider->id];
        $old = $this->submit($this->supervisor, $body)->json('data.requests.0.id');
        $third = Division::create(['code_division' => 'UJI', 'name' => 'Divisi Uji']);
        $this->outsider->forceFill(['division_id' => $third->id])->save();

        $this->decide($this->otherSupervisor, $old, 'approve')->assertJsonValidationErrors('decision');
        $this->assertFalse($this->task->fresh()->assignedTo($this->outsider));

        // Filing again for the new division replaces the stale request.
        $this->submit($this->supervisor, $body)->assertCreated()->assertJsonPath('data.requests.1.status', 'cancelled');
    }

    public function test_an_old_pending_request_stays_listed_behind_a_long_history(): void
    {
        $pending = $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->outsider->id])->json('data.requests.0.id');

        foreach (range(1, 21) as $ignored) {
            $id = $this->submit($this->supervisor, ['type' => 'forward', 'division_id' => $this->other->id])->json('data.requests.0.id');
            $this->decide($this->admin, $id, 'reject')->assertOk();
        }

        $this->actingAs($this->supervisor)->getJson("/api/tasks/{$this->task->id}")
            ->assertJsonCount(21, 'data.requests')
            ->assertJsonPath('data.requests.0.id', $pending);
    }

    public function test_reopening_starts_a_new_cycle_for_the_self_approval_ban(): void
    {
        $this->task->evidences()->create(['submitter_id' => $this->staff->id, 'type' => 'link', 'url' => 'https://example.com/hasil']);
        $pics = fn (array $ids) => $this->actingAs($this->admin)->patchJson("/api/tasks/{$this->task->id}/assignment", ['version' => $this->task->fresh()->version, 'pic_ids' => $ids])->assertOk();
        $review = fn (Account $actor) => $this->actingAs($actor)->postJson("/api/tasks/{$this->task->id}/reviews", ['decision' => 'approve', 'version' => $this->task->fresh()->version]);
        $onReview = fn () => $this->task->fresh()->forceFill(['status' => TaskStatus::OnReview])->save();

        // The second supervisor is a PIC in the first cycle only; the first one stays into the second.
        $second = $this->account(Role::SUPERVISOR, $this->own);
        $pics([$this->staff->id, $second->id, $this->supervisor->id]);
        $this->travel(1)->minutes();
        $pics([$this->staff->id, $this->supervisor->id]);
        $onReview();
        $review($second)->assertJsonValidationErrors('decision');
        $review($this->admin)->assertOk();
        $this->travel(1)->minutes();
        $this->actingAs($this->admin)->postJson("/api/tasks/{$this->task->id}/reopen", ['version' => $this->task->fresh()->version, 'reason' => 'Perlu diperbaiki'])->assertOk();
        $this->travel(1)->minutes();
        // Released after the reopening, so still a PIC of this cycle.
        $pics([$this->staff->id]);
        $onReview();

        $review($this->supervisor)->assertJsonValidationErrors('decision');
        $this->actingAs($second)->getJson('/api/tasks')->assertJsonPath('data.0.can_approve', true);
        $review($second)->assertOk();
    }

    public function test_reopening_cancels_the_requests_of_the_previous_cycle(): void
    {
        $id = $this->submit($this->supervisor, ['type' => 'pic', 'account_id' => $this->outsider->id])->json('data.requests.0.id');
        $this->task->forceFill(['status' => TaskStatus::Done, 'completed_at' => now()])->save();

        $this->actingAs($this->admin)->postJson("/api/tasks/{$this->task->id}/reopen", ['version' => $this->task->fresh()->version, 'reason' => 'Perlu diperbaiki'])
            ->assertOk()
            ->assertJsonPath('data.requests.0.status', 'cancelled');
        $this->decide($this->otherSupervisor, $id, 'approve')->assertJsonValidationErrors('decision');
        $this->assertFalse($this->task->fresh()->assignedTo($this->outsider));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function submit(Account $actor, array $body): TestResponse
    {
        return $this->actingAs($actor)->postJson("/api/tasks/{$this->task->id}/requests", $body);
    }

    private function decide(Account $actor, int $id, string $decision): TestResponse
    {
        return $this->actingAs($actor)->patchJson("/api/tasks/{$this->task->id}/requests/{$id}", ['decision' => $decision]);
    }

    private function account(string $role, Division $division): Account
    {
        return Account::create([
            'fullname' => "Akun {$role}",
            'username' => strtolower($role).'.uji'.Account::count(),
            'password' => 'Scratch-Pass-123!',
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division->id,
        ]);
    }
}
