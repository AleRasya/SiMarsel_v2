<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaskCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
