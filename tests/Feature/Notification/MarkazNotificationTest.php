<?php

namespace Tests\Feature\Notification;

use App\Enums\TaskStatus;
use App\Exceptions\MarkazApiException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Account;
use App\Models\Division;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\Role;
use App\Models\SyncLog;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Services\Markaz\MarkazExecutionGuard;
use App\Services\Markaz\MarkazNotificationService;
use App\Services\NotificationReminderService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarkazNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['notifications.enabled' => true, 'notifications.reminders_enabled' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00:00', 'Asia/Jakarta'));
    }

    public function test_failed_job_alerts_gate_authorized_active_accounts_once_per_day(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-admin');
        $manager = $this->account(Role::MANAGER, 'markaz-manager');
        $staff = $this->account(Role::EMPLOYEE, 'markaz-staff');
        $supervisor = $this->account(Role::SUPERVISOR, 'markaz-supervisor');
        $freelance = $this->account(Role::FREELANCE, 'markaz-freelance');
        $inactive = $this->account(Role::EMPLOYEE, 'markaz-inactive', false);
        $platform = Platform::factory()->create(['name' => 'JadiASN']);
        $job = new SyncMarkazUnit($platform->id, 'transaction', '2026-12-23', '2026-12-23', now()->toIso8601String());

        app(MarkazNotificationService::class)->syncFailed($job, new MarkazApiException('http_error', 500));

        foreach ([$admin, $manager, $staff, $supervisor] as $recipient) {
            $notice = $recipient->notifications()->sole();
            $this->assertSame('markaz.sync_failed', $notice->type);
            $this->assertSame('markaz.fail:2026-12-23', $notice->dedupe_key);
            $this->assertSame('/markaz', $notice->data['action_url']);
        }
        foreach ([$freelance, $inactive] as $excluded) {
            $this->assertSame(0, $excluded->notifications()->count());
        }
    }

    public function test_failed_job_payload_contains_only_safe_error_code_and_unit_context(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-safe');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);
        $job = new SyncMarkazUnit($platform->id, 'transaction', '2026-12-23', '2026-12-23', now()->toIso8601String());

        app(MarkazNotificationService::class)->syncFailed($job, new \RuntimeException('SQLSTATE token=secret https://private.example'));

        $data = $recipient->notifications()->sole()->data;
        $this->assertSame('unknown_error', $data['error_code']);
        $this->assertSame(1, $data['failed_units_count']);
        $this->assertSame('JadiASN', $data['units'][0]['platform_name']);
        $this->assertStringNotContainsString('secret', json_encode($data));
        $this->assertStringNotContainsString('SQLSTATE', json_encode($data));
        $this->assertStringNotContainsString('private.example', json_encode($data));
    }

    public function test_failed_job_merges_unit_names_and_suppresses_later_failure_until_next_wib_day(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-merge');
        $first = Platform::factory()->create(['name' => 'JadiASN']);
        $second = Platform::factory()->create(['name' => 'JadiBUMN']);
        SyncLog::create([
            'platform_id' => $first->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => '2026-12-20', 'date_to' => '2026-12-20', 'status' => 'failed',
            'started_at' => now()->subMinute(), 'finished_at' => now(),
        ]);
        $service = app(MarkazNotificationService::class);
        $job = new SyncMarkazUnit($second->id, 'downloader', '2026-12-20', '2026-12-20', now()->toIso8601String());

        $service->syncFailed($job, new MarkazApiException('http_error', 503));
        $notice = $recipient->notifications()->first();
        $this->assertNotNull($notice);
        $this->assertSame(2, $notice->data['failed_units_count']);
        $this->assertStringContainsString('JadiASN (transaction)', $notice->data['body']);
        $this->assertStringContainsString('JadiBUMN (downloader)', $notice->data['body']);

        $third = Platform::factory()->create(['name' => 'JadiCPNS']);
        $service->syncFailed(new SyncMarkazUnit($third->id, 'transaction', '2026-12-20', '2026-12-20', now()->toIso8601String()), null);
        $this->assertSame(1, $recipient->notifications()->where('type', 'markaz.sync_failed')->count());

        $this->travelTo(CarbonImmutable::parse('2026-12-24 00:00:00', 'Asia/Jakarta'));
        $service->syncFailed(new SyncMarkazUnit($third->id, 'transaction', '2026-12-20', '2026-12-20', now()->toIso8601String()), null);
        $this->assertDatabaseHas('notifications', ['dedupe_key' => 'markaz.fail:2026-12-24']);
    }

    public function test_unit_that_succeeded_on_retry_is_not_listed_as_failed(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-retry');
        $retried = Platform::factory()->create(['name' => 'Platform A']);
        $failed = Platform::factory()->create(['name' => 'Platform B']);
        $log = fn (string $status, int $minutesAgo) => SyncLog::create([
            'platform_id' => $retried->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => '2026-12-20', 'date_to' => '2026-12-20', 'status' => $status,
            'started_at' => now()->subMinutes($minutesAgo + 1), 'finished_at' => now()->subMinutes($minutesAgo),
        ]);
        $log('failed', 10);
        $log('success', 5);

        $service = app(MarkazNotificationService::class);
        $service->syncFailed(new SyncMarkazUnit($failed->id, 'transaction', '2026-12-20', '2026-12-20', now()->toIso8601String()), null);
        $service->syncFailed(new SyncMarkazUnit($failed->id, 'transaction', '2026-12-20', '2026-12-20', now()->toIso8601String()), null);

        $notice = $recipient->notifications()->sole();
        $this->assertSame('Sinkronisasi Markaz gagal: 1 unit', $notice->data['title']);
        $this->assertSame('Platform B (transaction) 20 Des 2026', $notice->data['body']);
        $this->assertSame([$failed->id], array_column($notice->data['units'], 'platform_id'));
    }

    public function test_same_platform_and_dataset_on_different_dates_count_as_separate_units(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-dates');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);
        $log = fn (string $date, string $status, int $minutesAgo) => SyncLog::create([
            'platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => $date, 'date_to' => $date, 'status' => $status,
            'started_at' => now()->subMinutes($minutesAgo + 1), 'finished_at' => now()->subMinutes($minutesAgo),
        ]);
        $log('2026-12-21', 'failed', 30);
        $log('2026-12-20', 'failed', 20);
        $log('2026-12-20', 'success', 10);

        app(MarkazNotificationService::class)->syncFailed(new SyncMarkazUnit($platform->id, 'transaction', '2026-12-22', '2026-12-22', now()->toIso8601String()), null);

        $notice = $recipient->notifications()->sole();
        $this->assertSame('Sinkronisasi Markaz gagal: 2 unit', $notice->data['title']);
        $this->assertSame(2, $notice->data['failed_units_count']);
        $this->assertSame('JadiASN (transaction) 21 Des 2026, JadiASN (transaction) 22 Des 2026', $notice->data['body']);
        $this->assertSame(['2026-12-21', '2026-12-22'], array_column($notice->data['units'], 'date_from'));
    }

    public function test_four_failed_ranges_stay_in_one_alert_with_every_range_in_units(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-four');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);
        foreach (['2026-12-24', '2026-12-25', '2026-12-26'] as $i => $date) {
            SyncLog::create([
                'platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
                'date_from' => $date, 'date_to' => $date, 'status' => 'failed',
                'started_at' => now()->subMinutes(40 - $i), 'finished_at' => now()->subMinutes(30 - $i),
            ]);
        }

        $service = app(MarkazNotificationService::class);
        $service->syncFailed(new SyncMarkazUnit($platform->id, 'transaction', '2026-12-27', '2026-12-27', now()->toIso8601String()), null);
        $service->syncFailed(new SyncMarkazUnit($platform->id, 'transaction', '2026-12-27', '2026-12-27', now()->toIso8601String()), null);

        $notice = $recipient->notifications()->sole();
        $this->assertSame('Sinkronisasi Markaz gagal: 4 unit', $notice->data['title']);
        $this->assertSame(
            ['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'],
            array_column($notice->data['units'], 'date_from'),
        );
        $this->assertSame(array_column($notice->data['units'], 'date_from'), array_column($notice->data['units'], 'date_to'));
    }

    public function test_failure_window_uses_application_timezone_at_0630_and_2330_wib(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-window');
        $today = Platform::factory()->create(['name' => 'Hari ini']);
        $yesterday = Platform::factory()->create(['name' => 'Kemarin']);
        foreach ([[$today, '2026-12-23 06:00:00'], [$yesterday, '2026-12-22 23:30:00']] as [$platform, $finishedAt]) {
            SyncLog::create([
                'platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
                'date_from' => '2026-12-20', 'date_to' => '2026-12-20', 'status' => 'failed',
                'started_at' => $finishedAt, 'finished_at' => $finishedAt,
            ]);
        }
        $job = new SyncMarkazUnit($today->id, 'downloader', '2026-12-20', '2026-12-20', now()->toIso8601String());

        $this->travelTo(CarbonImmutable::parse('2026-12-23 06:30:00', 'Asia/Jakarta'));
        app(MarkazNotificationService::class)->syncFailed($job, null);
        $notice = $recipient->notifications()->sole();
        $this->assertSame(2, $notice->data['failed_units_count']);
        $this->assertStringNotContainsString('Kemarin (transaction)', $notice->data['body']);

        $this->travelTo(CarbonImmutable::parse('2026-12-23 23:30:00', 'Asia/Jakarta'));
        $recipient->notifications()->delete();
        app(MarkazNotificationService::class)->syncFailed($job, null);
        $lateNotice = $recipient->notifications()->sole();
        $this->assertSame(2, $lateNotice->data['failed_units_count']);
        $this->assertStringNotContainsString('Kemarin (transaction)', $lateNotice->data['body']);
    }

    public function test_failed_job_notifies_end_to_end_without_mock(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-failed-e2e');
        $platform = Platform::factory()->create();
        $log = SyncLog::create([
            'platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => '2026-12-20', 'date_to' => '2026-12-20', 'status' => 'running',
            'started_at' => now(), 'finished_at' => null,
        ]);
        $job = new SyncMarkazUnit($platform->id, 'transaction', '2026-12-20', '2026-12-20', now()->toIso8601String());
        $job->runId = 'failed-e2e-test';
        $guard = app(MarkazExecutionGuard::class);
        $guard->cache()->put('markaz:job:failed-e2e-test:log', $log->id);

        $job->failed(new MarkazApiException('token_rejected', 401));

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertSame('token_rejected', $admin->notifications()->sole()->data['error_code']);
        $this->assertNull($guard->cache()->get('markaz:job:failed-e2e-test:log'));
    }

    public function test_notification_error_does_not_break_failed_cleanup(): void
    {
        $guard = app(MarkazExecutionGuard::class);
        $job = new SyncMarkazUnit(1, 'transaction', '2026-12-20', '2026-12-20', now()->toIso8601String());
        $log = SyncLog::create([
            'platform_id' => Platform::factory()->create()->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => '2026-12-20', 'date_to' => '2026-12-20', 'status' => 'running',
            'started_at' => now(), 'finished_at' => null,
        ]);
        $job->runId = 'failed-cleanup-test';
        $guard->cache()->put('markaz:job:failed-cleanup-test:log', $log->id);
        $guard->cache()->put('markaz:job:failed-cleanup-test:failures', 2);
        $service = $this->mock(MarkazNotificationService::class);
        $service->shouldReceive('syncFailed')->once()->andThrow(new \RuntimeException('delivery unavailable'));

        $job->failed(new \RuntimeException('sync failed'));

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertNull($guard->cache()->get('markaz:job:failed-cleanup-test:log'));
        $this->assertNull($guard->cache()->get('markaz:job:failed-cleanup-test:failures'));
    }

    public function test_token_expiring_is_per_token_and_sent_only_to_gate_authorized_accounts(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-token-admin');
        $freelance = $this->account(Role::FREELANCE, 'markaz-token-freelance');
        $token = MarkazApiToken::create(['token' => 'super-secret-token-value', 'expires_at' => now()->addDays(2)]);

        app(MarkazNotificationService::class)->sendTokenExpiring();
        app(MarkazNotificationService::class)->sendTokenExpiring();

        $notice = $admin->notifications()->sole();
        $this->assertSame('markaz.token_expiring', $notice->type);
        $this->assertSame('markaz.token:'.$token->id.':2026-12-23', $notice->dedupe_key);
        $this->assertSame('Berlaku sampai 25 Des 2026', $notice->data['body']);
        $this->assertSame('/markaz', $notice->data['action_url']);
        $this->assertStringNotContainsString('super-secret-token-value', json_encode($notice->data));
        $this->assertSame(0, $freelance->notifications()->count());
    }

    public function test_expired_token_alerts_and_missing_or_distant_token_does_not(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-expired');
        $token = MarkazApiToken::create(['token' => 'expired-secret-token', 'expires_at' => now()->subDay()]);

        app(MarkazNotificationService::class)->sendTokenExpiring();

        $notice = $admin->notifications()->sole();
        $this->assertSame('expired', $notice->data['state']);
        $this->assertSame($token->id, $notice->data['token_id']);
        $this->assertStringNotContainsString('expired-secret-token', json_encode($notice->data));

        $admin->notifications()->delete();
        $token->update(['expires_at' => now()->addDays(5)]);
        app(MarkazNotificationService::class)->sendTokenExpiring();
        $this->assertSame(0, $admin->notifications()->count());

        $token->delete();
        app(MarkazNotificationService::class)->sendTokenExpiring();
        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_token_alert_respects_reminders_flag_and_new_token_id_same_day(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-rotate');
        MarkazApiToken::create(['token' => 'old-secret', 'expires_at' => now()->addDays(2)]);
        config(['notifications.reminders_enabled' => false]);
        app(MarkazNotificationService::class)->sendTokenExpiring();
        $this->assertSame(0, $admin->notifications()->count());

        config(['notifications.reminders_enabled' => true]);
        app(MarkazNotificationService::class)->sendTokenExpiring();
        MarkazApiToken::query()->delete();
        $rotated = MarkazApiToken::create(['token' => 'new-secret', 'expires_at' => now()->addDays(2)]);
        app(MarkazNotificationService::class)->sendTokenExpiring();

        $this->assertSame(2, $admin->notifications()->count());
        $this->assertDatabaseHas('notifications', ['dedupe_key' => 'markaz.token:'.$rotated->id.':2026-12-23']);
    }

    public function test_markaz_alert_followed_by_ten_reminders_still_reaches_the_popup_query(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-popup');
        $marker = $this->actingAs($admin)->getJson('/api/notifications/unread-count')->assertOk()->json('data.latest_seq');
        MarkazApiToken::create(['token' => 'popup-secret', 'expires_at' => now()->addDays(2)]);
        app(MarkazNotificationService::class)->sendTokenExpiring();
        $division = Division::create(['code_division' => 'POP', 'name' => 'Popup']);
        foreach (Task::factory()->count(10)->create(['division_id' => $division->id, 'deadline' => '2026-12-23', 'status' => TaskStatus::Todo]) as $task) {
            TaskAssignment::create(['task_id' => $task->id, 'account_id' => $admin->id, 'assigned_by' => $admin->id, 'assigned_at' => now()]);
        }
        app(NotificationReminderService::class)->send();

        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 11);
        $this->getJson('/api/notifications?filter=unread&severity=action&after_seq='.$marker)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'markaz.token_expiring');
        $panel = $this->getJson('/api/notifications?per_page=20')->assertOk()->assertJsonCount(11, 'data');
        $this->assertSame('markaz.token_expiring', $panel->json('data.10.type'));
    }

    private function account(string $roleCode, string $name, bool $active = true): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $roleCode)->value('id'),
            'fullname' => $name,
            'username' => $name.'.markaz',
            'password' => 'Secret123!',
            'is_active' => $active,
        ]);
    }
}
