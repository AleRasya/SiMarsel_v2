<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskEvidence;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCrossDivisionAccessTest extends TestCase
{
    use RefreshDatabase;

    private const SUMMARY_KEYS = ['id', 'title', 'division', 'status', 'deadline', 'is_summary', 'can_view_detail', 'can_edit', 'can_change_status', 'can_review', 'can_assign', 'can_delete'];

    private Division $division;

    private Account $manager;

    private Account $supervisor;

    private Account $staff;

    private Account $freelance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DivisionSeeder::class, RoleSeeder::class, PermissionSeeder::class, TaskCategorySeeder::class]);
        $this->division = Division::where('code_division', 'MKT')->firstOrFail();
        $this->manager = $this->account(Role::MANAGER);
        $this->supervisor = $this->account(Role::SUPERVISOR);
        $this->staff = $this->account(Role::EMPLOYEE);
        $this->freelance = $this->account(Role::FREELANCE);
    }

    public function test_a_freelance_who_is_not_pic_gets_only_the_summary_everywhere(): void
    {
        $task = $this->task(['description' => 'Rahasia', 'start_date' => '2026-12-01', 'deadline' => '2026-12-10', 'priority' => 'urgent']);
        $this->actingAs($this->freelance);

        foreach (['/api/tasks' => 'data.0', "/api/tasks/{$task->id}" => 'data', "/api/tasks/{$task->id}/preview" => 'data'] as $url => $path) {
            $data = $this->getJson($url)->assertOk()->json($path);
            $this->assertEqualsCanonicalizing(self::SUMMARY_KEYS, array_keys($data), $url);
            $this->assertFalse($data['can_view_detail']);
        }

        foreach (['activities', 'evidences', 'comments', 'reviews'] as $hidden) {
            $this->getJson("/api/tasks/{$task->id}/{$hidden}")->assertForbidden();
        }

        $deadline = $this->getJson('/api/tasks/calendar?month=2026-12')->assertOk()->json('data.deadlines.0');
        $this->assertArrayNotHasKey('description', $deadline);
        $this->assertArrayNotHasKey('pics', $deadline);

        $item = $this->getJson('/api/tasks/schedule?from=2026-12-07&to=2026-12-13')->assertOk()->json('data.0');
        $this->assertSame('2026-12-10', $item['start_date']);
        $this->assertNull($item['priority']);
        $this->getJson('/api/tasks/schedule?from=2026-11-30&to=2026-12-06')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_hidden_fields_cannot_be_probed_by_a_freelance_and_monitoring_hides_priority(): void
    {
        $this->task(['priority' => 'urgent', 'start_date' => '2026-12-01'], $this->staff);
        $this->actingAs($this->freelance);

        foreach (['priority=urgent', "pic_id={$this->staff->id}", 'filter_mode=date&date_field=start_date&date=2026-12-01'] as $filter) {
            $this->getJson("/api/tasks?{$filter}")->assertOk()->assertJsonCount(0, 'data');
        }

        $data = $this->getJson('/api/tasks/monitoring?scope=tasklist')->assertOk()->json('data');
        $this->assertSame(1, $data['metrics']['total_tasks']);
        $this->assertSame(0, $data['metrics']['urgent']);
        $this->assertSame(0, $data['by_priority']['urgent']['total']);
    }

    public function test_an_active_freelance_pic_sees_the_detail_and_loses_it_when_released(): void
    {
        $task = $this->task([], $this->freelance);
        $this->actingAs($this->freelance)->getJson("/api/tasks/{$task->id}/comments")->assertOk();

        $task->activeAssignments()->update(['unassigned_at' => now()]);

        $this->getJson("/api/tasks/{$task->id}/comments")->assertForbidden();
        $this->getJson("/api/tasks/{$task->id}")->assertOk()->assertJsonPath('data.is_summary', true);
    }

    public function test_a_revision_returns_the_task_to_on_process(): void
    {
        $task = $this->task(['status' => TaskStatus::OnReview], $this->staff);

        $this->actingAs($this->manager)
            ->postJson("/api/tasks/{$task->id}/reviews", ['version' => $task->version, 'decision' => 'revision', 'note' => 'Perbaiki'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_a_reviewer_who_was_ever_a_pic_cannot_approve_but_may_request_a_revision(): void
    {
        $task = $this->task(['status' => TaskStatus::OnReview], $this->supervisor);
        $this->evidence($task, $this->supervisor);
        $task->activeAssignments()->update(['unassigned_at' => now()]);
        $approve = ['version' => $task->version, 'decision' => 'approve'];
        $this->actingAs($this->supervisor);

        $this->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.can_review', true)->assertJsonPath('data.can_approve', false);
        $this->postJson("/api/tasks/{$task->id}/reviews", $approve)->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->actingAs($this->manager)->postJson("/api/tasks/{$task->id}/reviews", $approve)->assertOk();
    }

    public function test_a_supervisor_no_longer_maintains_categories_and_only_an_admin_deactivates_a_used_one(): void
    {
        $this->actingAs($this->supervisor)->getJson('/api/task-categories')->assertForbidden();

        $used = $this->task([])->category;
        $status = "/api/task-categories/{$used->id}/status";
        $this->actingAs($this->manager)->getJson("/api/task-categories/{$used->id}")->assertOk()->assertJsonPath('data.can_deactivate', false);
        $this->patchJson($status, ['is_active' => false])->assertForbidden();
        $this->actingAs($this->account(Role::ADMIN))->patchJson($status, ['is_active' => false])->assertOk();

        $unused = TaskCategory::where('code', 'administrasi')->firstOrFail();
        $this->actingAs($this->manager)->patchJson("/api/task-categories/{$unused->id}/status", ['is_active' => false])->assertOk();
    }

    public function test_a_manager_of_the_task_withdraws_evidence_of_someone_else_only_with_a_reason(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress], $this->staff);
        $evidence = $this->evidence($task, $this->staff);
        $url = "/api/tasks/{$task->id}/evidences/{$evidence->id}";

        $this->actingAs($this->freelance)->deleteJson($url, ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->supervisor)->getJson("/api/tasks/{$task->id}/evidences")
            ->assertJsonPath('data.0.can_delete', true)->assertJsonPath('data.0.needs_reason', true);
        $this->deleteJson($url, ['reason' => '  '])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->deleteJson($url, ['reason' => 'Berkas salah'])->assertOk();

        $this->assertSoftDeleted($evidence);
        $this->assertStringContainsString('Berkas salah', $task->activities()->latest('id')->first()->description());
    }

    public function test_evidence_stays_locked_from_ready_review_and_outside_the_supervisors_division(): void
    {
        $locked = $this->task(['status' => TaskStatus::ReadyReview], $this->staff);
        $evidence = $this->evidence($locked, $this->staff);
        $this->actingAs($this->manager)->deleteJson("/api/tasks/{$locked->id}/evidences/{$evidence->id}", ['reason' => 'x'])
            ->assertUnprocessable();

        $other = $this->task(['division_id' => Division::where('code_division', 'CRT')->value('id')], $this->staff);
        $foreign = $this->evidence($other, $this->staff);
        $this->actingAs($this->supervisor)->deleteJson("/api/tasks/{$other->id}/evidences/{$foreign->id}", ['reason' => 'x'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function task(array $attributes, ?Account $pic = null): Task
    {
        $factory = $pic ? Task::factory()->withPics($pic) : Task::factory();

        return $factory->create([
            'division_id' => $this->division->id,
            'creator_id' => $this->manager->id,
            'category_id' => TaskCategory::where('code', 'desain')->value('id'),
            'start_date' => null,
            'deadline' => null,
            ...$attributes,
        ])->refresh();
    }

    private function evidence(Task $task, Account $submitter): TaskEvidence
    {
        return $task->evidences()->create(['submitter_id' => $submitter->id, 'type' => TaskEvidence::LINK, 'url' => 'https://example.com/hasil']);
    }

    private function account(string $role): Account
    {
        return Account::create([
            'fullname' => "Akun {$role}",
            'username' => strtolower($role).'.uji'.Account::count(),
            'password' => 'Scratch-Pass-123!',
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $this->division->id,
        ]);
    }
}
