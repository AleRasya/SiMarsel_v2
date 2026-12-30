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
use App\Services\Markaz\MarkazSyncDispatcher;
use App\Services\NotificationReminderService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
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

    /**
     * Runs one tracked sync process without a worker: queued jobs are captured, then finished in the
     * given order with a matching SyncLog, as SyncMarkazUnit::handle()/failed() would.
     *
     * @param  list<array{0: Platform, 1: string, 2: string, 3: string}>  $units  platform, dataset, date, outcome
     */
    private function runProcess(string $key, array $units, ?callable $beforeLast = null): void
    {
        Bus::fake();
        $service = app(MarkazNotificationService::class);
        $jobs = [];
        $service->trackProcess($key, function ($queue) use ($units, &$jobs) {
            foreach ($units as [$platform, $dataset, $date]) {
                $job = new SyncMarkazUnit($platform->id, $dataset, $date, $date, now()->toIso8601String());
                $queue($job);
                $jobs[] = $job;
            }
        });
        foreach ($units as $i => [$platform, $dataset, $date, $outcome]) {
            if ($i === count($units) - 1 && $beforeLast) {
                $beforeLast();
            }
            if ($outcome !== 'failed-before-log') {
                SyncLog::create([
                    'platform_id' => $platform->id, 'sync_type' => $dataset, 'trigger_type' => 'scheduler',
                    'date_from' => $date, 'date_to' => $date, 'status' => $outcome === 'success' ? 'success' : 'failed',
                    'started_at' => now(), 'finished_at' => now(),
                ]);
            }
            $outcome === 'success'
                ? $service->unitFinished($jobs[$i]->processKey, $jobs[$i]->runId)
                : $service->unitFailed($jobs[$i], new MarkazApiException('http_error', 500));
        }
    }

    public function test_process_alert_goes_to_gate_authorized_active_accounts_once_after_last_unit(): void
    {
        $admin = $this->account(Role::ADMIN, 'markaz-admin');
        $manager = $this->account(Role::MANAGER, 'markaz-manager');
        $staff = $this->account(Role::EMPLOYEE, 'markaz-staff');
        $supervisor = $this->account(Role::SUPERVISOR, 'markaz-supervisor');
        $freelance = $this->account(Role::FREELANCE, 'markaz-freelance');
        $inactive = $this->account(Role::EMPLOYEE, 'markaz-inactive', false);
        $platform = Platform::factory()->create(['name' => 'JadiASN']);

        $this->runProcess('scheduler:hourly:2026-12-23T08:00:00+07:00', [[$platform, 'transaction', '2026-12-23', 'failed']]);

        foreach ([$admin, $manager, $staff, $supervisor] as $recipient) {
            $notice = $recipient->notifications()->sole();
            $this->assertSame('markaz.sync_failed', $notice->type);
            $this->assertSame('markaz.fail:scheduler:hourly:2026-12-23T08:00:00+07:00', $notice->dedupe_key);
            $this->assertSame('/markaz', $notice->data['action_url']);
            $this->assertSame('http_error', $notice->data['error_code']);
        }
        foreach ([$freelance, $inactive] as $excluded) {
            $this->assertSame(0, $excluded->notifications()->count());
        }
    }

    public function test_failed_payload_contains_only_safe_error_code_and_unit_context(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-safe');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);
        $job = new SyncMarkazUnit($platform->id, 'transaction', '2026-12-23', '2026-12-23', now()->toIso8601String());

        // A job without a process (queued before tracking existed) still alerts for its own unit.
        app(MarkazNotificationService::class)->unitFailed($job, new \RuntimeException('SQLSTATE token=secret https://private.example'));

        $data = $recipient->notifications()->sole()->data;
        $this->assertSame('unknown_error', $data['error_code']);
        $this->assertSame(1, $data['failed_units_count']);
        $this->assertSame('JadiASN', $data['units'][0]['platform_name']);
        $this->assertStringNotContainsString('secret', json_encode($data));
        $this->assertStringNotContainsString('SQLSTATE', json_encode($data));
        $this->assertStringNotContainsString('private.example', json_encode($data));
    }

    public function test_two_failures_at_different_times_and_one_success_send_one_alert_after_the_last_unit(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-a');
        $asn = Platform::factory()->create(['name' => 'JadiASN']);
        $bumn = Platform::factory()->create(['name' => 'JadiBUMN']);

        $this->runProcess('scheduler:hourly:a', [
            [$asn, 'transaction', '2026-12-23', 'failed'],
            [$bumn, 'downloader', '2026-12-23', 'success'],
            [$bumn, 'transaction', '2026-12-23', 'failed'],
        ], beforeLast: fn () => $this->assertSame(0, $recipient->notifications()->count(), 'no alert before the last unit finishes'));

        $notice = $recipient->notifications()->sole();
        $this->assertSame('Sinkronisasi Markaz gagal: 2 unit', $notice->data['title']);
        $this->assertSame('JadiASN (transaction) 23 Des 2026, JadiBUMN (transaction) 23 Des 2026', $notice->data['body']);
    }

    public function test_process_where_every_unit_succeeds_sends_no_alert(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-b');
        $platform = Platform::factory()->create();

        $this->runProcess('scheduler:hourly:b', [
            [$platform, 'transaction', '2026-12-23', 'success'],
            [$platform, 'downloader', '2026-12-23', 'success'],
        ]);

        $this->assertSame(0, $recipient->notifications()->count());
    }

    public function test_alert_is_sent_when_the_last_unit_to_finish_succeeds(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-c');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);

        $this->runProcess('scheduler:hourly:c', [
            [$platform, 'transaction', '2026-12-23', 'failed'],
            [$platform, 'downloader', '2026-12-23', 'success'],
        ]);

        $this->assertSame(1, $recipient->notifications()->sole()->data['failed_units_count']);
    }

    public function test_summarized_process_clears_its_cache_and_a_later_retry_of_a_failed_unit_sends_nothing(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-cleanup');
        $platform = Platform::factory()->create();
        $key = 'scheduler:hourly:cleanup';

        $this->runProcess($key, [[$platform, 'transaction', '2026-12-23', 'failed'], [$platform, 'downloader', '2026-12-23', 'success']]);
        $this->assertSame(1, $recipient->notifications()->count());
        $cache = app(MarkazExecutionGuard::class)->cache();
        foreach (['pending', 'units', 'error', 'failed:'.$platform->id.':transaction:2026-12-23:2026-12-23'] as $suffix) {
            $this->assertFalse($cache->has('markaz:process:'.$key.':'.$suffix), $suffix);
        }

        // queue:retry of the failed job after the process ended: it belongs to no open process any more.
        $retried = new SyncMarkazUnit($platform->id, 'transaction', '2026-12-23', '2026-12-23', now()->toIso8601String());
        $retried->processKey = $key;
        app(MarkazNotificationService::class)->unitFailed($retried, null);
        app(MarkazNotificationService::class)->unitFinished($key, $retried->runId);

        $this->assertSame(1, $recipient->notifications()->count());
        $this->assertFalse($cache->has('markaz:process:'.$key.':pending'));
        $this->assertFalse($cache->has('markaz:process:'.$key.':error'));
    }

    public function test_two_processes_on_the_same_day_send_two_alerts(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-d');
        $platform = Platform::factory()->create();

        $this->runProcess('scheduler:hourly:2026-12-23T08:00:00+07:00', [[$platform, 'transaction', '2026-12-23', 'failed']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 09:00:00', 'Asia/Jakarta'));
        $this->runProcess('scheduler:hourly:2026-12-23T09:00:00+07:00', [[$platform, 'transaction', '2026-12-23', 'failed']]);

        $this->assertSame(2, $recipient->notifications()->where('type', 'markaz.sync_failed')->count());
    }

    public function test_unit_that_failed_before_writing_a_log_still_counts(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-nolog');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);

        $this->runProcess('history:backfill:nolog', [
            [$platform, 'transaction', '2026-12-21', 'failed-before-log'],
            [$platform, 'transaction', '2026-12-22', 'success'],
        ]);

        $this->assertSame('JadiASN (transaction) 21 Des 2026', $recipient->notifications()->sole()->data['body']);
    }

    public function test_unit_that_succeeded_on_retry_inside_the_process_is_not_listed_as_failed(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-retry');
        $retried = Platform::factory()->create(['name' => 'Platform A']);
        $failed = Platform::factory()->create(['name' => 'Platform B']);

        $this->runProcess('scheduler:hourly:retry', [
            [$failed, 'transaction', '2026-12-20', 'failed'],
            [$retried, 'transaction', '2026-12-20', 'success'],
        ], beforeLast: fn () => SyncLog::create([
            // An earlier attempt of the retried unit in the same process failed, then the retry succeeded.
            'platform_id' => $retried->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => '2026-12-20', 'date_to' => '2026-12-20', 'status' => 'failed',
            'started_at' => now(), 'finished_at' => now(),
        ]));

        $notice = $recipient->notifications()->sole();
        $this->assertSame('Sinkronisasi Markaz gagal: 1 unit', $notice->data['title']);
        $this->assertSame('Platform B (transaction) 20 Des 2026', $notice->data['body']);
    }

    public function test_four_failed_ranges_of_one_process_stay_in_one_alert_with_every_range_in_units(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-four');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);

        $this->runProcess('history:backfill:four', array_map(
            fn (string $date) => [$platform, 'transaction', $date, 'failed'],
            ['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'],
        ));

        $notice = $recipient->notifications()->sole();
        $this->assertSame('Sinkronisasi Markaz gagal: 4 unit', $notice->data['title']);
        $this->assertSame(['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'], array_column($notice->data['units'], 'date_from'));
        $this->assertSame(array_column($notice->data['units'], 'date_from'), array_column($notice->data['units'], 'date_to'));
    }

    public function test_success_of_the_same_unit_in_an_overlapping_process_does_not_hide_this_process_failure(): void
    {
        $recipient = $this->account(Role::ADMIN, 'markaz-overlap');
        $platform = Platform::factory()->create(['name' => 'JadiASN']);
        Bus::fake();
        $service = app(MarkazNotificationService::class);
        $queue = function (string $key, array $datasets) use ($service, $platform) {
            $jobs = [];
            $service->trackProcess($key, function ($queue) use ($datasets, $platform, &$jobs) {
                foreach ($datasets as $dataset) {
                    $queue($jobs[] = new SyncMarkazUnit($platform->id, $dataset, '2026-12-23', '2026-12-23', now()->toIso8601String()));
                }
            });

            return $jobs;
        };
        $log = fn (string $status) => SyncLog::create([
            'platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'scheduler',
            'date_from' => '2026-12-23', 'date_to' => '2026-12-23', 'status' => $status, 'started_at' => now(), 'finished_at' => now(),
        ]);
        [$aTransaction, $aDownloader] = $queue('scheduler:finalize:overlap', ['transaction', 'downloader']);
        [$bTransaction] = $queue('history:backfill:overlap', ['transaction']);

        $log('failed');
        $service->unitFailed($aTransaction, new MarkazApiException('http_error', 500));
        // The other process re-runs the same unit and succeeds before process A finishes.
        $log('success');
        $service->unitFinished($bTransaction->processKey, $bTransaction->runId);
        $service->unitFinished($aDownloader->processKey, $aDownloader->runId);

        $notice = $recipient->notifications()->sole();
        $this->assertSame('markaz.fail:scheduler:finalize:overlap', $notice->dedupe_key);
        $this->assertSame('JadiASN (transaction) 23 Des 2026', $notice->data['body']);
    }

    public function test_hourly_dispatcher_tracks_every_queued_unit_as_one_process(): void
    {
        config(['markaz.enabled' => true, 'markaz.platforms' => [Platform::factory()->create()->slug]]);
        $this->mock(MarkazExecutionGuard::class, function ($mock) {
            $mock->shouldReceive('assertSharedConfiguration');
            $mock->shouldReceive('cache')->andReturn(Cache::store('array'));
        });
        Bus::fake();

        app(MarkazSyncDispatcher::class)->hourly();

        $keys = Bus::dispatched(SyncMarkazUnit::class)->map(fn ($job) => $job->processKey)->unique()->values()->all();
        $this->assertSame(['scheduler:hourly:2026-12-23T08:00:00+07:00'], $keys);
        $this->assertSame(2, Bus::dispatched(SyncMarkazUnit::class)->count());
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
        $service->shouldReceive('unitFailed')->once()->andThrow(new \RuntimeException('delivery unavailable'));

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
