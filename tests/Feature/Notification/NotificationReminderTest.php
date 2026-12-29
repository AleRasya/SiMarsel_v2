<?php

namespace Tests\Feature\Notification;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Services\NotificationReminderService;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['notifications.enabled' => true, 'notifications.reminders_enabled' => true]);
    }

    public function test_task_due_tomorrow_and_today_sends_once_to_active_pics(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 00:30:00', 'Asia/Jakarta'));
        $division = Division::create(['code_division' => 'REM', 'name' => 'Reminder']);
        $pic = $this->account(Role::EMPLOYEE, 'due-pic', $division);
        $task = Task::factory()->create(['division_id' => $division->id, 'deadline' => '2026-12-23', 'status' => TaskStatus::Todo]);
        TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $pic->id, 'assigned_at' => now()]);

        app(NotificationReminderService::class)->send();

        $notification = $pic->notifications()->sole();
        $this->assertSame('task.deadline_reminder', $notification->type);
        $this->assertSame("task.due:{$task->id}:2026-12-23", $notification->dedupe_key);
        $this->assertSame('info', $notification->data['severity']);
        $this->assertStringContainsString('Tenggat 23 Des 2026', $notification->data['body']);
    }

    public function test_task_deadlines_tomorrow_today_and_yesterday_map_to_due_and_overdue(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00:00', 'Asia/Jakarta'));
        $division = Division::create(['code_division' => 'REM3', 'name' => 'Reminder']);
        $pic = $this->account(Role::EMPLOYEE, 'three-dates-pic', $division);
        foreach ([
            ['2026-12-24', 'task.deadline_reminder'],
            ['2026-12-23', 'task.deadline_reminder'],
            ['2026-12-22', 'task.overdue'],
        ] as [$deadline, $type]) {
            $task = Task::factory()->create(['division_id' => $division->id, 'deadline' => $deadline, 'status' => TaskStatus::InProgress]);
            TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $pic->id, 'assigned_at' => now()]);
        }

        app(NotificationReminderService::class)->send();

        $this->assertSame(2, $pic->notifications()->where('type', 'task.deadline_reminder')->count());
        $this->assertSame(1, $pic->notifications()->where('type', 'task.overdue')->count());
    }

    public function test_wib_boundary_and_rerun_use_local_calendar_date(): void
    {
        $this->seed(DatabaseSeeder::class);
        $division = Division::create(['code_division' => 'REM2', 'name' => 'Reminder']);
        $pic = $this->account(Role::EMPLOYEE, 'boundary-pic', $division);
        $task = Task::factory()->create(['division_id' => $division->id, 'deadline' => '2026-12-23', 'status' => TaskStatus::Todo]);
        TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $pic->id, 'assigned_at' => now()]);

        $this->travelTo(CarbonImmutable::parse('2026-12-22 23:59:00', 'Asia/Jakarta'));
        app(NotificationReminderService::class)->send();
        $this->travelTo(CarbonImmutable::parse('2026-12-23 00:30:00', 'Asia/Jakarta'));
        app(NotificationReminderService::class)->send();

        $this->assertSame(2, $pic->notifications()->where('type', 'task.deadline_reminder')->count());
        $this->assertEqualsCanonicalizing([
            'task.due:'.$task->id.':2026-12-22',
            'task.due:'.$task->id.':2026-12-23',
        ], $pic->notifications()->pluck('dedupe_key')->all());
    }

    public function test_overdue_notifies_cross_division_pic_and_only_task_division_supervisor(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00:00', 'Asia/Jakarta'));
        $taskDivision = Division::create(['code_division' => 'DUE', 'name' => 'Due']);
        $otherDivision = Division::create(['code_division' => 'OTHER', 'name' => 'Other']);
        $pic = $this->account(Role::EMPLOYEE, 'overdue-pic', $otherDivision);
        $supervisor = $this->account(Role::SUPERVISOR, 'overdue-spv', $taskDivision);
        $otherSupervisor = $this->account(Role::SUPERVISOR, 'other-spv', $otherDivision);
        $collaboratorSupervisor = $this->account(Role::SUPERVISOR, 'collaborator-spv', $otherDivision);
        $task = Task::factory()->create(['division_id' => $taskDivision->id, 'deadline' => '2026-12-22', 'status' => TaskStatus::InProgress]);
        $task->collaboratingDivisions()->attach($otherDivision->id);
        TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $pic->id, 'assigned_at' => now()]);

        app(NotificationReminderService::class)->send();

        $this->assertSame('task.overdue', $pic->notifications()->sole()->type);
        $this->assertSame('task.overdue', $supervisor->notifications()->sole()->type);
        $this->assertSame(0, $otherSupervisor->notifications()->count());
        $this->assertSame(0, $collaboratorSupervisor->notifications()->count());
    }

    public function test_done_soft_deleted_and_h_plus_two_tasks_are_skipped(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00:00', 'Asia/Jakarta'));
        $division = Division::create(['code_division' => 'SKIP', 'name' => 'Skip']);
        $pic = $this->account(Role::EMPLOYEE, 'skip-pic', $division);
        foreach ([
            ['2026-12-23', TaskStatus::Done],
            ['2026-12-23', TaskStatus::Todo],
            ['2026-12-25', TaskStatus::Todo],
            ['2026-12-21', TaskStatus::Todo],
        ] as $index => [$deadline, $status]) {
            $task = Task::factory()->create(['division_id' => $division->id, 'deadline' => $deadline, 'status' => $status]);
            TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $pic->id, 'assigned_at' => now()]);
            if ($index === 1) {
                $task->delete();
            }
        }

        app(NotificationReminderService::class)->send();

        $this->assertSame(0, $pic->notifications()->count());
    }

    public function test_rerun_same_day_creates_no_duplicate_and_skips_inactive_pics(): void
    {
        $this->seed(DatabaseSeeder::class);
        $division = Division::create(['code_division' => 'RERUN', 'name' => 'Rerun']);
        $active = $this->account(Role::EMPLOYEE, 'rerun-active', $division);
        $inactive = $this->account(Role::EMPLOYEE, 'rerun-inactive', $division);
        $inactive->update(['is_active' => false]);
        $task = Task::factory()->create(['division_id' => $division->id, 'deadline' => now()->toDateString(), 'status' => TaskStatus::Todo]);
        foreach ([$active, $inactive] as $pic) {
            TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $active->id, 'assigned_at' => now()]);
        }

        app(NotificationReminderService::class)->send();
        app(NotificationReminderService::class)->send();

        $this->assertSame(1, $active->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
    }

    public function test_content_due_notifies_both_pics_and_skips_posted_or_archived(): void
    {
        $this->seed([DatabaseSeeder::class, CreativeDeskOptionSeeder::class]);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00:00', 'Asia/Jakarta'));
        $division = Division::create(['code_division' => 'CONTENT', 'name' => 'Content']);
        $pic = $this->account(Role::EMPLOYEE, 'content-pic', $division);
        $marketing = $this->account(Role::EMPLOYEE, 'content-marketing', $division);
        $due = Content::factory()->create(['upload_date' => '2026-12-24', 'pic_account_id' => $pic->id, 'marketing_user_id' => $marketing->id]);
        Content::factory()->create(['upload_date' => '2026-12-24', 'production_status' => 'creative:7', 'pic_account_id' => $pic->id, 'marketing_user_id' => $marketing->id]);
        Content::factory()->create(['upload_date' => '2026-12-24', 'archived' => true, 'pic_account_id' => $pic->id, 'marketing_user_id' => $marketing->id]);

        app(NotificationReminderService::class)->send();

        $this->assertSame('content.deadline_reminder', $pic->notifications()->sole()->type);
        $this->assertSame('content.deadline_reminder', $marketing->notifications()->sole()->type);
        $this->assertSame('content.due:'.$due->id.':2026-12-23', $pic->notifications()->sole()->dedupe_key);
        $this->assertSame('Tanggal upload 24 Des 2026', $pic->notifications()->sole()->data['body']);
    }

    public function test_disabled_flag_skips_reminders(): void
    {
        $this->seed(DatabaseSeeder::class);
        $division = Division::create(['code_division' => 'OFF', 'name' => 'Disabled']);
        $pic = $this->account(Role::EMPLOYEE, 'disabled-pic', $division);
        $task = Task::factory()->create(['division_id' => $division->id, 'deadline' => now()->toDateString(), 'status' => TaskStatus::Todo]);
        TaskAssignment::create(['task_id' => $task->id, 'account_id' => $pic->id, 'assigned_by' => $pic->id, 'assigned_at' => now()]);
        $content = Content::factory()->create(['upload_date' => now()->toDateString(), 'pic_account_id' => $pic->id, 'marketing_user_id' => $pic->id]);
        config(['notifications.enabled' => false]);

        app(NotificationReminderService::class)->send();

        $this->assertDatabaseCount('notifications', 0);

        config(['notifications.enabled' => true, 'notifications.reminders_enabled' => false]);
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
        $this->assertDatabaseHas('contents', ['id' => $content->id]);
        app(NotificationReminderService::class)->send();
        $this->assertDatabaseCount('notifications', 0);
    }

    private function account(string $roleCode, string $name, Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $roleCode)->value('id'),
            'division_id' => $division->id,
            'fullname' => $name,
            'username' => $name.'.reminder',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }
}
