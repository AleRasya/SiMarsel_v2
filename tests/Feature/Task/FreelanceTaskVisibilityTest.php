<?php

namespace Tests\Feature\Task;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\CalendarEvent;
use App\Models\Division;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskEvidence;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FreelanceTaskVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $finance;

    private Account $admin;

    private Account $manager;

    private Account $supervisor;

    private Account $employee;

    private Account $freelance1;

    private Account $freelance2;

    private Task $taskA;

    private Task $taskB;

    private Task $taskC;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PermissionSeeder::class]);
        Storage::fake('local');

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->finance = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->admin = $this->makeAccount(Role::ADMIN, 'admin.vis', null);
        $this->manager = $this->makeAccount(Role::MANAGER, 'mgr.vis', $this->marketing);
        $this->supervisor = $this->makeAccount(Role::SUPERVISOR, 'spv.vis', $this->marketing);
        $this->employee = $this->makeAccount(Role::EMPLOYEE, 'emp.vis', $this->marketing);
        $this->freelance1 = $this->makeAccount(Role::FREELANCE, 'frl1.vis', null);
        $this->freelance2 = $this->makeAccount(Role::FREELANCE, 'frl2.vis', null);

        $this->taskA = Task::factory()->withPics($this->freelance1)->create([
            'title' => 'Task Milik F1',
            'division_id' => $this->marketing->id,
            'creator_id' => $this->admin->id,
            'status' => TaskStatus::InProgress,
            'deadline' => '2026-12-20',
        ]);
        $this->taskB = Task::factory()->withPics($this->freelance2)->create([
            'title' => 'Task Milik F2',
            'division_id' => $this->finance->id,
            'creator_id' => $this->admin->id,
            'status' => TaskStatus::Todo,
            'deadline' => '2026-12-21',
        ]);
        $this->taskC = Task::factory()->create([
            'title' => 'Task Tanpa PIC',
            'division_id' => $this->finance->id,
            'creator_id' => $this->admin->id,
            'status' => TaskStatus::Backlog,
            'deadline' => '2026-12-22',
        ]);
    }

    public function test_freelance_only_sees_their_own_active_pic_tasks_in_list_monitoring_calendar_and_meta(): void
    {
        $this->actingAs($this->freelance1);

        // List (all_tasks and my_tasks)
        foreach (['all_tasks', 'my_tasks'] as $scope) {
            $this->getJson("/api/tasks?scope={$scope}")
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $this->taskA->id)
                ->assertJsonPath('meta.status_counts.in_progress', 1)
                ->assertJsonPath('meta.status_counts.todo', 0)
                ->assertJsonPath('meta.status_counts.backlog', 0);
        }

        // Monitoring (both tasklist and report scopes)
        foreach (['tasklist', 'report'] as $scope) {
            $this->getJson("/api/tasks/monitoring?scope={$scope}")
                ->assertOk()
                ->assertJsonPath('data.metrics.total_tasks', 1)
                ->assertJsonPath('data.metrics.on_process', 1)
                ->assertJsonPath('data.metrics.todo', 0)
                ->assertJsonPath('data.metrics.backlog', 0);
        }

        // Calendar deadlines
        $this->getJson('/api/tasks/calendar?month=2026-12')
            ->assertOk()
            ->assertJsonCount(1, 'data.deadlines')
            ->assertJsonPath('data.deadlines.0.id', $this->taskA->id);

        // Meta: pics only from visible tasks, permissions exclude task.view_all
        $this->getJson('/api/tasks/meta')
            ->assertOk()
            ->assertJsonPath('data.permissions', ['task.change_status', 'task.update'])
            ->assertJsonCount(1, 'data.pics')
            ->assertJsonPath('data.pics.0.id', $this->freelance1->id);
    }

    public function test_freelance_cannot_access_other_tasks_detail_preview_comments_activities_reviews_or_evidences(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        Storage::disk('local')->put('task-evidences/b.png', $png);
        Storage::disk('local')->put('task-evidences/a.png', $png);

        $evidenceA = TaskEvidence::create([
            'task_id' => $this->taskA->id,
            'submitter_id' => $this->freelance1->id,
            'type' => 'file',
            'file_name' => 'a.png',
            'file_path' => 'task-evidences/a.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($png),
        ]);
        $evidenceB = TaskEvidence::create([
            'task_id' => $this->taskB->id,
            'submitter_id' => $this->freelance2->id,
            'type' => 'file',
            'file_name' => 'b.png',
            'file_path' => 'task-evidences/b.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($png),
        ]);
        TaskComment::create([
            'task_id' => $this->taskB->id,
            'author_id' => $this->freelance2->id,
            'content' => 'Komentar rahasia F2',
        ]);

        $this->actingAs($this->freelance1);

        // Allowed on own task A
        $this->getJson("/api/tasks/{$this->taskA->id}")->assertOk();
        $this->getJson("/api/tasks/{$this->taskA->id}/preview")->assertOk();
        $this->getJson("/api/tasks/{$this->taskA->id}/comments")->assertOk();
        $this->getJson("/api/tasks/{$this->taskA->id}/activities")->assertOk();
        $this->getJson("/api/tasks/{$this->taskA->id}/reviews")->assertOk();
        $this->getJson("/api/tasks/{$this->taskA->id}/evidences")->assertOk();
        $this->get("/api/tasks/{$this->taskA->id}/evidences/{$evidenceA->id}/download")->assertOk();
        $this->get("/api/tasks/{$this->taskA->id}/evidences/{$evidenceA->id}/preview")->assertOk();

        // Forbidden (403) on task B (other PIC) and task C (no PIC)
        foreach ([$this->taskB, $this->taskC] as $other) {
            $this->getJson("/api/tasks/{$other->id}")->assertForbidden();
            $this->getJson("/api/tasks/{$other->id}/preview")->assertForbidden();
            $this->getJson("/api/tasks/{$other->id}/comments")->assertForbidden();
            $this->getJson("/api/tasks/{$other->id}/activities")->assertForbidden();
            $this->getJson("/api/tasks/{$other->id}/reviews")->assertForbidden();
            $this->getJson("/api/tasks/{$other->id}/evidences")->assertForbidden();
        }

        $this->get("/api/tasks/{$this->taskB->id}/evidences/{$evidenceB->id}/download")->assertForbidden();
        $this->get("/api/tasks/{$this->taskB->id}/evidences/{$evidenceB->id}/preview")->assertForbidden();
    }

    public function test_released_freelance_pic_immediately_loses_access_to_the_task(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        Storage::disk('local')->put('task-evidences/a2.png', $png);
        $evidenceA = TaskEvidence::create([
            'task_id' => $this->taskA->id,
            'submitter_id' => $this->freelance1->id,
            'type' => 'file',
            'file_name' => 'a2.png',
            'file_path' => 'task-evidences/a2.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($png),
        ]);

        // Release F1 as PIC of task A
        $this->taskA->activeAssignments()
            ->where('account_id', $this->freelance1->id)
            ->update(['unassigned_at' => now(), 'unassigned_by' => $this->admin->id]);

        $this->actingAs($this->freelance1);

        $this->getJson('/api/tasks')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/tasks/monitoring?scope=tasklist')->assertOk()->assertJsonPath('data.metrics.total_tasks', 0);
        $this->getJson('/api/tasks/monitoring?scope=report')->assertOk()->assertJsonPath('data.metrics.total_tasks', 0);
        $this->getJson('/api/tasks/calendar?month=2026-12')->assertOk()->assertJsonCount(0, 'data.deadlines');
        $this->getJson("/api/tasks/{$this->taskA->id}")->assertForbidden();
        $this->getJson("/api/tasks/{$this->taskA->id}/comments")->assertForbidden();
        $this->get("/api/tasks/{$this->taskA->id}/evidences/{$evidenceA->id}/download")->assertForbidden();
        $this->get("/api/tasks/{$this->taskA->id}/evidences/{$evidenceA->id}/preview")->assertForbidden();
    }

    public function test_freelance_timeline_schedule_is_scoped_to_active_pic_tasks_while_preserving_agendas_and_other_roles(): void
    {
        $period = '/api/tasks/schedule?from=2026-12-18&to=2026-12-25';
        $sharedEvent = CalendarEvent::factory()->create(['start_at' => '2026-12-20', 'end_at' => null, 'division_id' => null]);
        $financeInternal = CalendarEvent::factory()->internalTo($this->finance)->create(['start_at' => '2026-12-21', 'end_at' => null]);

        // Freelance 1 only sees Task A + shared agenda (Task B and Task C hidden, including under division filter)
        $this->actingAs($this->freelance1);
        $data = $this->getJson($period)->assertOk()->json('data');
        $this->assertSame([$this->taskA->id], collect($data)->where('type', 'task')->pluck('id')->values()->all());
        $this->assertSame([$sharedEvent->id], collect($data)->where('type', 'event')->pluck('id')->values()->all());

        $finFiltered = $this->getJson($period.'&division=FIN')->assertOk()->json('data');
        $this->assertSame([], collect($finFiltered)->where('type', 'task')->pluck('id')->values()->all());
        $this->assertSame([$sharedEvent->id], collect($finFiltered)->where('type', 'event')->pluck('id')->values()->all());
        $this->assertNotContains($financeInternal->id, collect($finFiltered)->where('type', 'event')->pluck('id')->all());

        // Employee, Supervisor, Manager, and Admin still see all divisions' tasks on the Timeline
        foreach ([$this->employee, $this->supervisor, $this->manager, $this->admin] as $account) {
            $roleSchedule = $this->actingAs($account)->getJson($period)->assertOk()->json('data');
            $this->assertEqualsCanonicalizing(
                [$this->taskA->id, $this->taskB->id, $this->taskC->id],
                collect($roleSchedule)->where('type', 'task')->pluck('id')->all(),
            );
        }

        // Releasing F1 as PIC removes Task A from Freelance Timeline immediately while keeping agendas
        $this->taskA->activeAssignments()
            ->where('account_id', $this->freelance1->id)
            ->update(['unassigned_at' => now(), 'unassigned_by' => $this->admin->id]);

        $afterRelease = $this->actingAs($this->freelance1)->getJson($period)->assertOk()->json('data');
        $this->assertSame([], collect($afterRelease)->where('type', 'task')->pluck('id')->values()->all());
        $this->assertSame([$sharedEvent->id], collect($afterRelease)->where('type', 'event')->pluck('id')->values()->all());
    }

    public function test_employee_supervisor_manager_and_admin_still_see_all_tasks_and_monitoring_counts(): void
    {
        foreach ([$this->employee, $this->supervisor, $this->manager, $this->admin] as $account) {
            $this->actingAs($account);

            $this->getJson('/api/tasks')->assertOk()->assertJsonCount(3, 'data');
            $this->getJson('/api/tasks/monitoring?scope=tasklist')->assertOk()->assertJsonPath('data.metrics.total_tasks', 3);
            $this->getJson('/api/tasks/monitoring?scope=report')->assertOk()->assertJsonPath('data.metrics.total_tasks', 3);
            $this->getJson('/api/tasks/calendar?month=2026-12')->assertOk()->assertJsonCount(3, 'data.deadlines');
            $this->getJson("/api/tasks/{$this->taskA->id}")->assertOk();
            $this->getJson("/api/tasks/{$this->taskB->id}")->assertOk();
            $this->getJson("/api/tasks/{$this->taskC->id}")->assertOk();
        }
    }

    public function test_revoke_migration_removes_task_view_all_only_from_freelance_and_is_idempotent(): void
    {
        $migration = require database_path('migrations/2026_12_17_000002_revoke_task_view_all_from_freelance.php');
        $frlRoleId = DB::table('roles')->where('code_role', Role::FREELANCE)->value('id');
        $viewAllId = DB::table('permissions')->where('code', Permission::TASK_VIEW_ALL)->value('id');

        // Re-attach task.view_all to FRL to simulate pre-migration state
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $frlRoleId,
            'permission_id' => $viewAllId,
        ]);
        $this->assertDatabaseHas('role_permissions', ['role_id' => $frlRoleId, 'permission_id' => $viewAllId]);

        $migration->up();

        $this->assertDatabaseMissing('role_permissions', ['role_id' => $frlRoleId, 'permission_id' => $viewAllId]);

        // Other roles still keep task.view_all
        foreach ([Role::ADMIN, Role::MANAGER, Role::SUPERVISOR, Role::EMPLOYEE] as $code) {
            $roleId = DB::table('roles')->where('code_role', $code)->value('id');
            $this->assertDatabaseHas('role_permissions', ['role_id' => $roleId, 'permission_id' => $viewAllId]);
        }

        // Idempotent re-run
        $migration->up();
        $this->assertDatabaseMissing('role_permissions', ['role_id' => $frlRoleId, 'permission_id' => $viewAllId]);

        // Safe when role FRL or permission does not exist
        $frlAccountIds = DB::table('accounts')->where('role_id', $frlRoleId)->pluck('id');
        DB::table('task_assignments')->whereIn('account_id', $frlAccountIds)->delete();
        DB::table('accounts')->whereIn('id', $frlAccountIds)->delete();
        DB::table('roles')->where('id', $frlRoleId)->delete();
        $migration->up();
        $this->assertDatabaseMissing('roles', ['code_role' => Role::FREELANCE]);
    }

    private function makeAccount(string $roleCode, string $username, ?Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $roleCode)->value('id'),
            'division_id' => $division?->id,
            'fullname' => $username,
            'username' => $username,
            'password' => 'Secret123!',
        ]);
    }
}
