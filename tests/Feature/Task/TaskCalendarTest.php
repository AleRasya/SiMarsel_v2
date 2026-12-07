<?php

namespace Tests\Feature\Task;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\CalendarEvent;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TaskCalendarTest extends TestCase
{
    use RefreshDatabase;

    private const MONTH = '/api/tasks/calendar?month=2026-10';

    private Division $marketing;

    private Division $finance;

    private Account $admin;

    private Account $manager;

    private Account $staff;

    private Account $otherStaff;

    private Task $staffTask;

    private Task $otherStaffTask;

    private Task $financeTask;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-20 09:00:00');
        $this->seed(DatabaseSeeder::class);
        Division::query()->delete();

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->finance = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->admin = $this->account(Role::ADMIN, 'task.admin', null);
        $this->manager = $this->account(Role::MANAGER, 'mkt.manager', $this->marketing);
        $this->staff = $this->account(Role::EMPLOYEE, 'mkt.staff', $this->marketing);
        $this->otherStaff = $this->account(Role::EMPLOYEE, 'mkt.other', $this->marketing);

        $this->staffTask = $this->task('Update landing page', $this->marketing, $this->staff, '2026-10-15');
        $this->otherStaffTask = $this->task('Desain banner', $this->marketing, $this->otherStaff, '2026-10-22');
        $this->financeTask = $this->task('Laporan bulanan', $this->finance, null, '2026-10-31');
    }

    // Akses

    public function test_guest_cannot_open_the_calendar(): void
    {
        $this->getJson(self::MONTH)->assertUnauthorized();
    }

    public function test_admin_sees_the_deadlines_of_every_division(): void
    {
        $this->assertSame(
            [$this->staffTask->id, $this->otherStaffTask->id, $this->financeTask->id],
            $this->calendar($this->admin)->assertOk()->json('data.deadlines.*.id'),
        );
    }

    public function test_a_manager_sees_the_deadlines_of_every_division(): void
    {
        $this->assertSame([$this->staffTask->id, $this->otherStaffTask->id, $this->financeTask->id], $this->calendar($this->manager)->json('data.deadlines.*.id'));
    }

    public function test_staff_see_the_deadlines_of_every_division_but_only_open_their_own_for_editing(): void
    {
        $deadlines = collect($this->calendar($this->staff)->json('data.deadlines'));

        $this->assertSame([$this->staffTask->id, $this->otherStaffTask->id, $this->financeTask->id], $deadlines->pluck('id')->all());
        $this->assertSame([true, true, true], $deadlines->pluck('can_view_detail')->all());
    }

    public function test_a_division_filter_narrows_the_deadlines_to_that_division(): void
    {
        $this->actingAs($this->staff)->getJson(self::MONTH.'&division=FIN')->assertOk()->assertJsonCount(1, 'data.deadlines');
        $this->actingAs($this->manager)->getJson(self::MONTH.'&division=FIN')->assertOk()->assertJsonCount(1, 'data.deadlines');
        $this->assertSame(
            [$this->financeTask->id],
            $this->actingAs($this->admin)->getJson(self::MONTH.'&division=FIN')->json('data.deadlines.*.id'),
        );
    }

    public function test_the_calendar_is_read_only(): void
    {
        foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
            $this->actingAs($this->admin)->{$method}(self::MONTH)->assertMethodNotAllowed();
        }
    }

    // Deadline

    public function test_a_deadline_carries_the_task_as_in_the_tasklist_with_its_description(): void
    {
        $deadline = $this->calendar($this->staff)->json('data.deadlines.0');

        $this->assertSame([
            'id' => $this->staffTask->id,
            'title' => 'Update landing page',
            'division' => ['code_division' => 'MKT', 'name' => 'Marketing'],
            'pics' => [['id' => $this->staff->id, 'fullname' => 'Mkt Staff']],
            'priority' => 'high',
            'status' => 'in_progress',
            'deadline' => '2026-10-15',
            'can_view_detail' => true,
            'description' => 'Rincian tugas',
            'is_overdue' => true,
        ], collect($deadline)->only(['id', 'title', 'division', 'pics', 'priority', 'status', 'deadline', 'description', 'is_overdue', 'can_view_detail'])->all());

        $this->assertSame(
            $this->actingAs($this->staff)->getJson('/api/tasks?scope=my_tasks')->json('data.0.deadline'),
            $deadline['deadline'],
        );
    }

    public function test_a_passed_deadline_is_overdue_only_while_the_task_is_still_active(): void
    {
        $done = $this->task('Sudah selesai', $this->marketing, null, '2026-10-10', TaskStatus::Done);
        $dueToday = $this->task('Deadline hari ini', $this->marketing, null, '2026-10-20');

        $overdue = collect($this->calendar($this->admin)->json('data.deadlines'))->pluck('is_overdue', 'id');

        $this->assertTrue($overdue[$this->staffTask->id]);
        $this->assertFalse($overdue[$done->id]);
        $this->assertFalse($overdue[$dueToday->id]);
        $this->assertFalse($overdue[$this->otherStaffTask->id]);
    }

    public function test_only_deadlines_inside_the_month_are_listed_and_tasks_without_one_are_left_out(): void
    {
        $firstDay = $this->task('Hari pertama', $this->marketing, null, '2026-10-01');
        $this->task('Bulan sebelumnya', $this->marketing, null, '2026-09-30');
        $this->task('Bulan berikutnya', $this->marketing, null, '2026-11-01');
        $this->task('Tanpa deadline', $this->marketing, null, null);

        $this->assertSame(
            [$firstDay->id, $this->staffTask->id, $this->otherStaffTask->id, $this->financeTask->id],
            $this->calendar($this->admin)->json('data.deadlines.*.id'),
        );
    }

    // Agenda (is_shared dan divisi tujuan)

    public function test_a_shared_agenda_is_for_everyone_and_an_internal_one_for_admin_and_its_target_divisions_only(): void
    {
        $financeStaff = $this->account(Role::EMPLOYEE, 'fin.staff', $this->finance);
        $financeManager = $this->account(Role::MANAGER, 'fin.manager', $this->finance);
        $supervisor = $this->account(Role::SUPERVISOR, 'mkt.supervisor', $this->marketing);
        $freelance = $this->account(Role::FREELANCE, 'freelance', null);

        $shared = $this->event(['start_at' => '2026-10-05']);
        $forMarketing = $this->internal([$this->marketing], ['start_at' => '2026-10-06']);
        $forFinance = $this->internal([$this->finance], ['start_at' => '2026-10-07']);

        $this->assertSame([$shared->id, $forMarketing->id, $forFinance->id], $this->eventIds($this->admin));
        // Same division as the agenda: Manager, Supervisor, and Staff of Marketing see the Marketing agenda.
        $this->assertSame([$shared->id, $forMarketing->id], $this->eventIds($this->manager));
        $this->assertSame([$shared->id, $forMarketing->id], $this->eventIds($supervisor));
        $this->assertSame([$shared->id, $forMarketing->id], $this->eventIds($this->staff));
        // Another division: a Finance Manager does not see the Marketing agenda, and the other way round.
        $this->assertSame([$shared->id, $forFinance->id], $this->eventIds($financeManager));
        $this->assertSame([$shared->id, $forFinance->id], $this->eventIds($financeStaff));
        // No division: only shared agendas.
        $this->assertSame([$shared->id], $this->eventIds($freelance));
    }

    public function test_an_internal_agenda_reaches_every_target_division_and_not_its_organiser_alone(): void
    {
        $sales = Division::create(['code_division' => 'SLS', 'name' => 'Sales']);
        $salesStaff = $this->account(Role::EMPLOYEE, 'sls.staff', $sales);
        $financeManager = $this->account(Role::MANAGER, 'fin.manager', $this->finance);

        $crossDivision = $this->internal([$this->finance, $this->marketing], ['start_at' => '2026-10-08']);
        // Organised by Sales for Finance only: Sales accounts are not a target.
        $organisedBySales = $this->event(['is_shared' => false, 'division_id' => $sales->id, 'start_at' => '2026-10-09']);
        $organisedBySales->targetDivisions()->attach($this->finance->id);
        // Internal without a target division: Admin only.
        $adminOnly = $this->internal([], ['start_at' => '2026-10-10']);

        $this->assertSame([$crossDivision->id, $organisedBySales->id], $this->eventIds($financeManager));
        $this->assertSame([$crossDivision->id], $this->eventIds($this->staff));
        $this->assertSame([], $this->eventIds($salesStaff));
        $this->assertSame([$crossDivision->id, $organisedBySales->id, $adminOnly->id], $this->eventIds($this->admin));
    }

    public function test_an_inactive_account_sees_no_agenda(): void
    {
        $this->event(['start_at' => '2026-10-05']);
        $this->internal([$this->marketing], ['start_at' => '2026-10-06']);
        $this->staff->update(['is_active' => false]);

        $this->assertSame(0, CalendarEvent::visibleTo($this->staff->fresh())->count());
    }

    public function test_an_agenda_carries_its_general_information_and_no_task_link(): void
    {
        $agenda = $this->event([
            'title' => 'Tutup buku',
            'description' => 'Semua divisi menyerahkan laporan.',
            'start_at' => '2026-10-28',
            'end_at' => '2026-10-30',
        ]);

        $this->assertSame([
            'id' => $agenda->id,
            'title' => 'Tutup buku',
            'division' => null,
            'is_shared' => true,
            'target_divisions' => [],
            'start_date' => '2026-10-28',
            'end_date' => '2026-10-30',
            'description' => 'Semua divisi menyerahkan laporan.',
            'task_id' => null,
            'can_view_detail' => false,
        ], $this->calendar($this->staff)->json('data.events.0'));
    }

    public function test_an_internal_agenda_names_its_organiser_and_every_target_division(): void
    {
        $this->internal([$this->finance, $this->marketing], ['start_at' => '2026-10-07']);

        $event = $this->calendar($this->staff)->json('data.events.0');

        $this->assertSame(['code_division' => 'FIN', 'name' => 'Finance'], $event['division']);
        $this->assertFalse($event['is_shared']);
        $this->assertSame(
            [['code_division' => 'MKT', 'name' => 'Marketing'], ['code_division' => 'FIN', 'name' => 'Finance']],
            $event['target_divisions'],
        );
    }

    public function test_agendas_overlapping_the_month_edges_are_included_and_the_rest_left_out(): void
    {
        $fromLastMonth = $this->event(['start_at' => '2026-09-29', 'end_at' => '2026-10-01']);
        $intoNextMonth = $this->event(['start_at' => '2026-10-31', 'end_at' => '2026-11-02']);
        $this->event(['start_at' => '2026-09-30', 'end_at' => null]);
        $this->event(['start_at' => '2026-11-01', 'end_at' => '2026-11-03']);

        $this->assertSame([$fromLastMonth->id, $intoNextMonth->id], $this->eventIds($this->admin));
    }

    public function test_a_division_filter_keeps_the_agendas_it_organises_or_is_a_target_of_and_the_shared_ones_without_organiser(): void
    {
        $shared = $this->event(['start_at' => '2026-10-06']);
        $sharedByFinance = $this->event(['division_id' => $this->finance->id, 'start_at' => '2026-10-06']);
        $forMarketing = $this->internal([$this->marketing], ['start_at' => '2026-10-07']);
        $forFinance = $this->internal([$this->finance], ['start_at' => '2026-10-08']);
        $crossDivision = $this->internal([$this->finance, $this->marketing], ['start_at' => '2026-10-09']);

        $this->assertSame(
            [$shared->id, $forMarketing->id, $crossDivision->id],
            collect($this->actingAs($this->manager)->getJson(self::MONTH.'&division=MKT')->json('data.events'))->pluck('id')->all(),
        );
        $this->assertSame(
            [$shared->id, $sharedByFinance->id, $forFinance->id, $crossDivision->id],
            collect($this->actingAs($this->admin)->getJson(self::MONTH.'&division=FIN')->json('data.events'))->pluck('id')->all(),
        );
        // The focus never widens what an account may see.
        $this->assertSame(
            [$shared->id, $sharedByFinance->id, $crossDivision->id],
            collect($this->actingAs($this->staff)->getJson(self::MONTH.'&division=FIN')->json('data.events'))->pluck('id')->all(),
        );
    }

    public function test_an_empty_month_returns_empty_lists(): void
    {
        $this->actingAs($this->staff)->getJson('/api/tasks/calendar?month=2027-01')
            ->assertOk()
            ->assertExactJson(['data' => ['events' => [], 'deadlines' => []]]);
    }

    // Preview tugas (TASK-15)

    public function test_a_deadline_refers_to_its_task_while_an_agenda_refers_to_none(): void
    {
        $this->event(['is_shared' => true, 'start_at' => '2026-10-10 09:00:00']);

        $data = $this->calendar($this->staff)->assertOk()->json('data');

        $this->assertSame(
            [$this->staffTask->id, $this->otherStaffTask->id, $this->financeTask->id],
            array_column($data['deadlines'], 'task_id'),
        );
        $this->assertSame(array_column($data['deadlines'], 'id'), array_column($data['deadlines'], 'task_id'));
        $this->assertSame([null], array_column($data['events'], 'task_id'));
    }

    public function test_tasks_on_one_date_stay_one_item_each_with_every_active_pic(): void
    {
        $multiPic = $this->multiPicTask('2026-10-25', $this->staff, $this->otherStaff, $this->manager);
        $sameDate = $this->multiPicTask('2026-10-25', $this->staff);
        $multiPic->activeAssignments()->where('account_id', $this->manager->id)->update(['unassigned_at' => now(), 'unassigned_by' => $this->admin->id]);

        $items = collect($this->calendar($this->staff)->json('data.deadlines'))->where('deadline', '2026-10-25')->values();

        $this->assertSame([$multiPic->id, $sameDate->id], $items->pluck('task_id')->all());
        $this->assertSame(['Mkt Other', 'Mkt Staff'], array_column($items[0]['pics'], 'fullname'));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_deadlines(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->calendar(Account::findOrFail($this->staff->id))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $before = $queries();

        foreach (range(1, 10) as $day) {
            $this->multiPicTask(sprintf('2026-10-%02d', $day), $this->staff, $this->otherStaff, $this->manager);
        }

        $this->assertCount(13, $this->calendar($this->staff)->json('data.deadlines'));
        $this->assertSame($before, $queries());
    }

    // Validasi

    public function test_the_month_is_required_and_validated(): void
    {
        $this->actingAs($this->admin)->getJson('/api/tasks/calendar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month' => 'Bulan wajib diisi.']);

        foreach (['2026-13', '10-2026', '2026-10-01'] as $month) {
            $this->actingAs($this->admin)->getJson("/api/tasks/calendar?month={$month}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['month' => 'Bulan harus berformat YYYY-MM.']);
        }

        $this->actingAs($this->admin)->getJson(self::MONTH.'&division=XXX')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['division' => 'Divisi tidak ditemukan.']);
    }

    private function multiPicTask(string $deadline, Account ...$pics): Task
    {
        return Task::factory()->withPics(...$pics)->create([
            'division_id' => $this->marketing->id,
            'deadline' => $deadline,
        ]);
    }

    private function calendar(Account $account): TestResponse
    {
        return $this->actingAs($account)->getJson(self::MONTH);
    }

    /**
     * @return array<int, int>
     */
    private function eventIds(Account $account): array
    {
        return collect($this->calendar($account)->json('data.events'))->pluck('id')->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes): CalendarEvent
    {
        return CalendarEvent::factory()->create(['end_at' => null, ...$attributes]);
    }

    /**
     * @param  array<int, Division>  $targets
     * @param  array<string, mixed>  $attributes
     */
    private function internal(array $targets, array $attributes): CalendarEvent
    {
        return CalendarEvent::factory()->internalTo(...$targets)->create(['end_at' => null, ...$attributes]);
    }

    private function account(string $role, string $username, ?Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division?->id,
            'fullname' => ucwords(str_replace('.', ' ', $username)),
            'username' => $username,
            'password' => 'Password123!',
        ]);
    }

    private function task(string $title, Division $division, ?Account $pic, ?string $deadline, TaskStatus $status = TaskStatus::InProgress): Task
    {
        return Task::factory()->withPics(...($pic ? [$pic] : []))->create([
            'title' => $title,
            'description' => 'Rincian tugas',
            'division_id' => $division->id,
            'priority' => TaskPriority::High,
            'status' => $status,
            'start_date' => null,
            'deadline' => $deadline,
        ]);
    }
}
