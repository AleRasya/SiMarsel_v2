<?php

namespace Tests\Feature\Markaz;

use App\Exceptions\MarkazApiException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\Role;
use App\Models\SyncLog;
use App\Services\Markaz\DownloaderSyncService;
use App\Services\Markaz\MarkazApiClient;
use App\Services\Markaz\MarkazExecutionGuard;
use App\Services\Markaz\MarkazSyncDispatcher;
use App\Services\Markaz\TransactionSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class MarkazExecutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-24 14:00:00', 'Asia/Jakarta'));
        Sleep::fake(syncWithCarbon: true);
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database', 'markaz.request_attempts' => 3]);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'test-key', 'expires_at' => now()->addDay()]);
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    public function test_transient_http_error_retries_same_request_and_releases_http_lock(): void
    {
        Http::fakeSequence()->push([], 500)->push($this->downloader());
        $body = app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
        $this->assertSame(0, $body['data']['total']);
        Http::assertSentCount(2);
        $this->assertSame('14:00:05', now()->format('H:i:s'));
    }

    public function test_inline_retries_are_bounded_and_do_not_retry_unauthorized(): void
    {
        Http::fakeSequence()->push([], 503)->push([], 503)->push([], 503)->push([], 401);
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
            $this->fail('Expected exhausted retries.');
        } catch (MarkazApiException $exception) {
            $this->assertSame(503, $exception->httpStatus);
            Http::assertSentCount(3);
        }
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
            $this->fail('Expected unauthorized.');
        } catch (MarkazApiException $exception) {
            $this->assertSame(401, $exception->httpStatus);
            Http::assertSentCount(4);
        }
    }

    public function test_429_waits_retry_after_and_cooldown_is_shared_between_clients(): void
    {
        Http::fakeSequence()->push([], 429, ['Retry-After' => '60'])->push($this->downloader())
            ->push([], 429, ['Retry-After' => '120']);
        app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
        $this->assertSame('14:01:00', now()->format('H:i:s'));
        Http::assertSentCount(2);

        config(['markaz.request_attempts' => 1]);
        try {
            app(MarkazApiClient::class)->downloader('jadiasn', '2026-11-24');
        } catch (MarkazApiException $exception) {
            $this->assertSame(120, $exception->retryAfterSeconds);
        }
        try {
            app(MarkazApiClient::class)->downloader('cerebrum', '2026-11-24');
            $this->fail('Expected shared cooldown.');
        } catch (MarkazApiException $exception) {
            $this->assertSame('local_rate_limit', $exception->reason);
            Http::assertSentCount(3);
        }
    }

    public function test_sixty_requests_per_rolling_minute_is_shared_by_key_and_resets_after_window(): void
    {
        $guard = app(MarkazExecutionGuard::class);
        for ($i = 0; $i < 60; $i++) {
            $this->assertSame('ok', $guard->request('same-key', fn () => 'ok'));
        }
        $otherGuard = new MarkazExecutionGuard;
        try {
            $otherGuard->request('same-key', fn () => $this->fail('Must not execute a 61st request.'));
            $this->fail('Expected local rate limit.');
        } catch (MarkazApiException $exception) {
            $this->assertSame(60, $exception->retryAfterSeconds);
        }
        $this->assertSame('separate', $otherGuard->request('other-key', fn () => 'separate'));
        $this->travel(60)->seconds();
        $this->assertSame('ok', $guard->request('same-key', fn () => 'ok'));
    }

    public function test_one_global_http_request_at_a_time_even_for_different_keys(): void
    {
        $guard = app(MarkazExecutionGuard::class);
        $guard->request('one', function () use ($guard) {
            try {
                $guard->request('two', fn () => $this->fail('HTTP overlap must not run.'));
                $this->fail('Expected busy HTTP lock.');
            } catch (MarkazApiException $exception) {
                $this->assertSame('request_busy', $exception->reason);
            }
        });
        $this->assertSame('released', $guard->request('two', fn () => 'released'));
    }

    public function test_unit_guard_blocks_manual_sync_of_same_platform_but_other_datasets_are_independent(): void
    {
        $platform = Platform::factory()->create();
        $guard = app(MarkazExecutionGuard::class);
        $guard->unit($platform->id, 'downloader', function () use ($platform, $guard) {
            try {
                app(DownloaderSyncService::class)->sync($platform, '2026-11-24');
                $this->fail('Expected unit overlap to be blocked.');
            } catch (MarkazApiException $exception) {
                $this->assertSame('unit_busy', $exception->reason);
            }
            $this->assertSame('ok', $guard->unit($platform->id, 'transaction', fn () => 'ok'));
        });
        $this->assertDatabaseCount('sync_logs', 0);
        Http::assertNothingSent();
        Http::fake(['*' => Http::response($this->downloader())]);
        $this->assertSame('success', app(DownloaderSyncService::class)->sync($platform, '2026-11-24')->log->status);
    }

    public function test_dispatch_is_disabled_by_default_and_staged_rollout_freezes_dates_in_wib(): void
    {
        Queue::fake();
        $platform = Platform::factory()->create(['slug' => 'jadiasn']);
        Platform::factory()->create(['slug' => 'cerebrum']);
        config(['markaz.enabled' => false]);
        app(MarkazSyncDispatcher::class)->hourly();
        Queue::assertNothingPushed();
        config(['markaz.enabled' => true, 'markaz.platforms' => ['jadiasn']]);
        app(MarkazSyncDispatcher::class)->hourly();
        Queue::assertPushed(SyncMarkazUnit::class, 2);
        Queue::assertPushed(SyncMarkazUnit::class, fn ($job) => $job->platformId === $platform->id
            && $job->dataset === 'transaction' && $job->from === '2026-11-23' && $job->to === '2026-11-24'
            && $job->cycleAt === '2026-11-24T14:00:00+07:00' && $job->connection === 'markaz');
        Queue::assertPushed(SyncMarkazUnit::class, fn ($job) => $job->dataset === 'downloader' && $job->from === '2026-11-24');
        app(MarkazSyncDispatcher::class)->hourly();
        Queue::assertPushed(SyncMarkazUnit::class, 2);
    }

    public function test_finalization_dispatches_h_minus_two_through_h_minus_one_for_all_platforms(): void
    {
        Queue::fake();
        Platform::factory()->count(2)->create();
        config(['markaz.enabled' => true, 'markaz.platforms' => ['*']]);
        app(MarkazSyncDispatcher::class)->finalize();
        Queue::assertPushed(SyncMarkazUnit::class, 4);
        Queue::assertPushed(SyncMarkazUnit::class, fn ($job) => $job->from === '2026-11-22' && $job->to === '2026-11-23');
    }

    public function test_unique_queue_unit_ignores_cycle_and_trigger_and_releases_after_worker_success(): void
    {
        $platform = Platform::factory()->create();
        $a = new SyncMarkazUnit($platform->id, 'downloader', '2026-11-24', '2026-11-24', now()->toIso8601String());
        $b = new SyncMarkazUnit($platform->id, 'downloader', '2026-11-24', '2026-11-24', now()->addHour()->toIso8601String(), 'manual');
        $lock = app(UniqueLock::class);
        $this->assertTrue($lock->acquire($a));
        $this->assertFalse($lock->acquire($b));
        $lock->release($a);
        $this->assertTrue($lock->acquire($b));
        $lock->release($b);
    }

    public function test_job_handles_downloader_and_permanent_errors_fail_without_retry(): void
    {
        config(['markaz.request_attempts' => 1]);
        $platform = Platform::factory()->create();
        $job = $this->job($platform)->withFakeQueueInteractions();
        Http::fake(['*' => Http::response([], 401)]);
        $this->handle($job);
        $job->assertFailed();
        $job->assertNotReleased();
        $this->assertSame('failed', SyncLog::sole()->status);
    }

    public function test_job_respects_long_retry_after_and_caps_transient_failed_units_at_three(): void
    {
        config(['markaz.request_attempts' => 1]);
        $platform = Platform::factory()->create();
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '120'])]);
        $job = $this->job($platform)->withFakeQueueInteractions();
        $this->handle($job);
        $job->assertReleased(120);
        $this->travel(120)->seconds();
        $job = unserialize(serialize($job))->withFakeQueueInteractions();
        $this->handle($job);
        $job->assertReleased(120);
        $this->travel(120)->seconds();
        $job = unserialize(serialize($job))->withFakeQueueInteractions();
        $this->handle($job);
        $job->assertFailed();
        $job->assertNotReleased();
        Http::assertSentCount(3);
    }

    public function test_job_contention_is_released_without_consuming_network_failure_budget(): void
    {
        $platform = Platform::factory()->create();
        $job = $this->job($platform)->withFakeQueueInteractions();
        app(MarkazExecutionGuard::class)->unit($platform->id, 'downloader', fn () => $this->handle($job));
        $job->assertReleased(30);
        $job->assertNotFailed();
        $this->assertNull(app(MarkazExecutionGuard::class)->cache()->get('markaz:job:'.$job->runId.':failures'));
        $this->assertSame(now()->addHours(6)->timestamp, $job->retryUntil()->getTimestamp());
    }

    public function test_timeout_closes_only_the_running_log_registered_for_this_job(): void
    {
        $platform = Platform::factory()->create();
        $job = $this->job($platform);
        $own = SyncLog::create(['platform_id' => $platform->id, 'sync_type' => 'downloader', 'trigger_type' => 'scheduler', 'status' => 'running', 'records_fetched' => 1]);
        $other = $own->replicate();
        $other->save();
        app(MarkazExecutionGuard::class)->cache()->put('markaz:job:'.$job->runId.':log', $own->id, 86400);
        $job->failed(new \RuntimeException('private details'));
        $this->assertSame('partial', $own->refresh()->status);
        $this->assertSame('running', $other->refresh()->status);
        $this->assertStringNotContainsString('private', $own->error_message);
        $this->assertLessThan(config('queue.connections.markaz.retry_after'), $job->timeout);
    }

    public function test_database_worker_alerts_once_after_the_whole_scheduled_process_even_when_rerun_and_the_last_unit_succeeds(): void
    {
        config(['markaz.enabled' => true, 'markaz.platforms' => ['jadiasn'], 'notifications.enabled' => true]);
        Platform::factory()->create(['slug' => 'jadiasn', 'name' => 'JadiASN']);
        $admin = Account::create(['role_id' => Role::firstOrCreate(['code_role' => Role::ADMIN], ['name' => 'Admin'])->id,
            'username' => 'markaz-process-admin', 'fullname' => 'Admin', 'password' => 'synthetic1234']);
        Http::fake(fn ($request) => str_contains($request->url(), '/api/transaction')
            ? Http::response([], 401)
            : Http::response($this->downloader()));

        app(MarkazSyncDispatcher::class)->hourly();
        // The same cycle dispatched again while the first run is still queued adds no work and keeps the first run's state.
        app(MarkazSyncDispatcher::class)->hourly();
        $this->assertDatabaseCount('jobs', 2);
        $work = fn () => $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync', '--once' => true, '--timeout' => 900])->assertSuccessful();

        $work();
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame(0, $admin->notifications()->count(), 'no alert while a unit of the process is still queued');

        $work();
        $notice = $admin->notifications()->sole();
        $this->assertSame('markaz.fail:scheduler:hourly:2026-11-24T14:00:00+07:00', $notice->dedupe_key);
        $this->assertSame(1, $notice->data['failed_units_count']);
        $this->assertSame('transaction', $notice->data['units'][0]['dataset']);
    }

    public function test_database_queue_worker_consumes_a_real_serialized_job(): void
    {
        $platform = Platform::factory()->create();
        Http::fake(['*' => Http::response($this->downloader())]);
        SyncMarkazUnit::dispatch($platform->id, 'downloader', '2026-11-24', '2026-11-24', now()->toIso8601String());
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync', '--once' => true, '--timeout' => 900])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame('success', SyncLog::sole()->status);
        // Queue handler must release the unique reservation after processing.
        SyncMarkazUnit::dispatch($platform->id, 'downloader', '2026-11-24', '2026-11-24', now()->toIso8601String());
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_database_worker_records_permanent_failure_without_credentials_in_failed_jobs(): void
    {
        $platform = Platform::factory()->create();
        Http::fake(['*' => Http::response(['message' => 'test-key private@example.test'], 401)]);
        SyncMarkazUnit::dispatch($platform->id, 'downloader', '2026-11-24', '2026-11-24', now()->toIso8601String());
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $failure = DB::table('failed_jobs')->sole();
        $this->assertStringNotContainsString('test-key', $failure->exception.$failure->payload);
        $this->assertStringNotContainsString('private@', $failure->exception.$failure->payload);
        $this->assertSame('failed', SyncLog::sole()->status);
    }

    public function test_shared_cache_configuration_is_required_before_dispatch(): void
    {
        Queue::fake();
        config(['markaz.enabled' => true, 'markaz.platforms' => ['*'], 'markaz.cache_store' => 'array']);
        $this->expectExceptionMessage('invalid_execution_configuration');
        try {
            app(MarkazSyncDispatcher::class)->hourly();
        } finally {
            Queue::assertNothingPushed();
        }
    }

    public function test_job_does_not_serialize_customer_data_in_a_database_failure(): void
    {
        $platform = Platform::factory()->create();
        $driver = new \PDOException('private@example.test');
        $driver->errorInfo = ['23000', 1062, 'private@example.test'];
        $exception = new QueryException('mysql', 'insert customer ?', ['private@example.test'], $driver);
        $service = $this->mock(DownloaderSyncService::class);
        $service->shouldReceive('sync')->once()->andThrow($exception);
        try {
            $this->handle($this->job($platform));
            $this->fail('Expected infrastructure failure.');
        } catch (QueryException $safe) {
            $this->assertStringContainsString('23000', $safe->getMessage());
            $this->assertStringNotContainsString('private@', (string) $safe);
            $this->assertSame([], $safe->getBindings());
        }
    }

    public function test_scheduler_registers_hourly_and_0300_wib_finalization(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy('description');
        $this->assertSame('0 * * * *', $events['markaz-hourly']->expression);
        $this->assertSame('0 3 * * *', $events['markaz-finalize']->expression);
        $this->assertSame('Asia/Jakarta', $events['markaz-finalize']->timezone);
        config(['markaz.enabled' => false]);
        $this->assertFalse($events['markaz-hourly']->filtersPass(app()));
    }

    public function test_expired_queue_job_fails_without_http_and_does_not_extend_deadline_on_retry(): void
    {
        $platform = Platform::factory()->create();
        $job = $this->job($platform);
        $deadline = $job->deadline;
        dispatch($job);
        $this->travel(7)->hours();
        $this->assertSame($deadline, $job->retryUntil()->getTimestamp());
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync', '--once' => true])->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('jobs', 0);
    }

    private function job(Platform $platform): SyncMarkazUnit
    {
        return new SyncMarkazUnit($platform->id, 'downloader', '2026-11-24', '2026-11-24', now()->toIso8601String());
    }

    private function handle(SyncMarkazUnit $job): void
    {
        $job->handle(app(TransactionSyncService::class), app(DownloaderSyncService::class), app(MarkazExecutionGuard::class));
    }

    private function downloader(): array
    {
        return ['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => false]];
    }
}
