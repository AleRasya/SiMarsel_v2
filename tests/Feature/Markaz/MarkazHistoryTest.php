<?php

namespace Tests\Feature\Markaz;

use App\Jobs\Markaz\SyncMarkazHistoryUnit;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\DashboardSnapshot;
use App\Models\Downloader;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Services\Markaz\MarkazHistoryDispatcher;
use App\Services\Markaz\MarkazHistoryWindow;
use App\Services\Markaz\TransactionSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarkazHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Platform $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-23 01:00:00');
        config(['markaz.enabled' => true, 'markaz.platforms' => ['jadiasn'], 'markaz.base_url' => 'https://markaz.test',
            'markaz.cache_store' => 'database', 'markaz.request_attempts' => 1]);
        Http::preventStrayRequests();
        $this->platform = Platform::factory()->create(['slug' => 'jadiasn']);
        MarkazApiToken::create(['token' => 'synthetic-key', 'expires_at' => now()->addMonth()]);
    }

    private function at(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date, 'Asia/Jakarta'));
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync,markaz-manual,markaz-reconcile,markaz-backfill', '--once' => true, '--timeout' => 900])->assertSuccessful();
    }

    private function downloader(string $day, int $total = 0): array
    {
        return ['status' => true, 'data' => ['date' => $day, 'total' => $total, 'is_final' => true]];
    }

    public function test_monday_schedule_freezes_thirty_full_days_for_only_rollout_platforms(): void
    {
        Queue::fake();
        Platform::factory()->create(['slug' => 'cerebrum']);
        app(MarkazHistoryDispatcher::class)->reconcile();
        Queue::assertPushed(SyncMarkazHistoryUnit::class, 31);
        Queue::assertPushed(SyncMarkazHistoryUnit::class, fn ($job) => $job->dataset === 'downloader'
            && $job->from === '2026-10-24' && $job->to === '2026-11-22' && $job->queue === 'markaz-reconcile' && ! $job->publishSnapshots);
        Queue::assertNotPushed(SyncMarkazHistoryUnit::class, fn ($job) => $job->platformId !== $this->platform->id || $job->to > '2026-11-22');
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'markaz-reconcile');
        $this->assertNotNull($event);
        $this->assertSame('0 1 * * 1', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        config(['markaz.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));
        Http::assertNothingSent();
    }

    public function test_disabled_reconciliation_does_not_register_jobs(): void
    {
        Queue::fake();
        config(['markaz.enabled' => false]);
        app(MarkazHistoryDispatcher::class)->reconcile();
        Queue::assertNothingPushed();
    }

    public function test_command_covers_2024_leap_year_with_one_invocation_and_dry_run_has_no_writes(): void
    {
        config(['markaz.platforms' => ['*']]);
        Platform::factory()->create(['slug' => 'cerebrum']);
        $this->artisan('markaz:backfill', ['--to' => '2024-12-31', '--dry-run' => true])
            ->expectsOutput('756 unit; 0 unit sudah dalam antrean.')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_backfill_command_selects_multiple_platforms_and_validates_before_any_dispatch(): void
    {
        Queue::fake();
        config(['markaz.platforms' => ['*']]);
        Platform::factory()->create(['slug' => 'cerebrum']);
        $this->artisan('markaz:backfill', ['--platform' => ['jadiasn', 'cerebrum'], '--dataset' => 'transaction', '--from' => '2024-01-01', '--to' => '2024-01-02'])->assertSuccessful();
        Queue::assertPushed(SyncMarkazHistoryUnit::class, 4);
        Queue::assertPushed(SyncMarkazHistoryUnit::class, fn ($job) => $job->queue === 'markaz-backfill' && $job->from === '2024-01-01');
        $this->artisan('markaz:backfill', ['--platform' => ['unknown']])->assertFailed();
        $this->artisan('markaz:backfill', ['--from' => '2023-12-31'])->assertFailed();
        $this->artisan('markaz:backfill', ['--from' => '2024-01-02', '--to' => '2024-01-01'])->assertFailed();
        $this->artisan('markaz:backfill', ['--to' => '2027-01-01'])->assertFailed();
        $this->artisan('markaz:backfill', ['--dataset' => 'invalid'])->assertFailed();
        Queue::assertPushed(SyncMarkazHistoryUnit::class, 4);
    }

    public function test_default_end_is_yesterday_and_outside_window_queue_date_is_next_opening(): void
    {
        $this->at('2026-11-24 14:00:00');
        Queue::fake();
        $this->artisan('markaz:backfill', ['--dataset' => 'downloader', '--from' => '2026-11-23'])->assertSuccessful();
        Queue::assertPushed(SyncMarkazHistoryUnit::class, fn ($job) => $job->from === '2026-11-23'
            && $job->to === '2026-11-23' && $job->delay->format('Y-m-d H:i:s') === '2026-11-25 01:00:00');
    }

    public function test_history_queued_during_day_runs_next_night_after_routine_six_hour_deadline(): void
    {
        $this->at('2026-11-24 14:00:00');
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        $this->assertSame(CarbonImmutable::parse('2026-11-25 01:00:00', 'Asia/Jakarta')->timestamp, DB::table('jobs')->value('available_at'));
        $this->at('2026-11-25 01:00:00');
        Http::fake(['*' => Http::response($this->downloader('2024-01-01'))]);
        $this->work();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame('backfill', SyncLog::sole()->trigger_type);
        $this->assertSame('success', SyncLog::sole()->status);
        $this->assertSame(0, Downloader::sole()->total);
        $this->assertDatabaseCount('dashboard_snapshots', 0);
    }

    public static function closedHours(): array
    {
        return [['00:59:59', '2026-11-23 01:00:00'], ['04:00:00', '2026-11-24 01:00:00'], ['12:00:00', '2026-11-24 01:00:00']];
    }

    #[DataProvider('closedHours')]
    public function test_previously_available_job_cannot_start_outside_window(string $hour, string $next): void
    {
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        $this->at('2026-11-23 '.$hour);
        DB::table('jobs')->update(['available_at' => now()->timestamp]);
        $this->work();
        Http::assertNothingSent();
        $this->assertDatabaseCount('sync_logs', 0);
        $this->assertSame(CarbonImmutable::parse($next, 'Asia/Jakarta')->timestamp, DB::table('jobs')->value('available_at'));
    }

    public function test_running_unit_may_finish_past_four_but_next_unit_waits_and_success_is_not_repeated(): void
    {
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-02-01', dataset: 'downloader');
        $this->at('2026-11-23 03:59:59');
        Http::fake(function ($request) {
            if (isset($request['date'])) {
                return Http::response($this->downloader($request['date'], 2));
            }
            $days = [];
            for ($day = CarbonImmutable::parse($request['start_date']); $day <= CarbonImmutable::parse($request['end_date']); $day = $day->addDay()) {
                $days[] = ['date' => $day->toDateString(), 'total' => 0, 'is_final' => true];
            }
            $this->at('2026-11-23 04:00:01');

            return Http::response(['status' => true, 'data' => $days]);
        });
        $this->work();
        $this->assertSame('success', SyncLog::sole()->status);
        $this->work();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('jobs', 1);
        $this->at('2026-11-24 01:00:00');
        $this->work();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('sync_logs', 2);
        $this->assertDatabaseCount('downloaders', 32);
        Http::assertSent(fn ($request) => ($request['date'] ?? null) === '2024-02-01');
    }

    public function test_worker_takes_routine_then_reconciliation_before_backfill_even_if_history_was_queued_first(): void
    {
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        app(MarkazHistoryDispatcher::class)->dispatch('reconciliation', '2026-11-22', '2026-11-22', dataset: 'downloader');
        SyncMarkazUnit::dispatch($this->platform->id, 'downloader', '2026-11-23', '2026-11-23', now()->toIso8601String());
        Http::fake(fn ($request) => Http::response($this->downloader($request['date'])));
        $this->work();
        $this->assertSame('scheduler', SyncLog::sole()->trigger_type);
        $this->work();
        $this->assertSame('reconciliation', SyncLog::latest('id')->first()->trigger_type);
        $this->assertDatabaseCount('jobs', 1);
        $this->work();
        $this->assertSame('backfill', SyncLog::latest('id')->first()->trigger_type);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_pending_history_deduplicates_across_nights_but_never_blocks_operational_job(): void
    {
        $first = app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        $this->at('2026-11-25 01:00:00');
        $second = app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        $this->assertSame(1, $first['queued']);
        $this->assertSame(1, $second['already_queued']);
        SyncMarkazUnit::dispatch($this->platform->id, 'downloader', '2024-01-01', '2024-01-01', now()->toIso8601String());
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_retry_failure_budget_survives_multiple_nights_and_permanent_failure_is_visible(): void
    {
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        Http::fake(['*' => Http::response([], 503)]);
        foreach (['2026-11-23', '2026-11-25', '2026-11-27'] as $day) {
            $this->at($day.' 01:00:00');
            $this->work();
        }
        Http::assertSentCount(3);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('sync_logs', 3);
        $this->assertDatabaseCount('downloaders', 0);
        $this->assertDatabaseCount('dashboard_snapshots', 0);
    }

    public function test_disabled_integration_defers_existing_history_without_network_or_losing_queue(): void
    {
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        config(['markaz.enabled' => false]);
        $this->work();
        Http::assertNothingSent();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('sync_logs', 0);
        $this->assertTrue(MarkazHistoryWindow::isOpen());
    }

    public function test_lower_priority_worker_still_defers_when_routine_is_ready(): void
    {
        app(MarkazHistoryDispatcher::class)->dispatch('backfill', '2024-01-01', '2024-01-01', dataset: 'downloader');
        SyncMarkazUnit::dispatch($this->platform->id, 'downloader', '2026-11-23', '2026-11-23', now()->toIso8601String());
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-backfill', '--once' => true])->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseCount('jobs', 2);
        $this->assertDatabaseCount('sync_logs', 0);
        $this->assertSame(now()->addSeconds(30)->timestamp, DB::table('jobs')->where('queue', 'markaz-backfill')->value('available_at'));
    }

    public function test_platform_outside_rollout_is_rejected_even_if_it_exists(): void
    {
        Platform::factory()->create(['slug' => 'cerebrum']);
        $this->artisan('markaz:backfill', ['--platform' => ['cerebrum']])->assertFailed();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_reconciliation_updates_existing_transaction_status_but_keeps_old_complete_snapshot(): void
    {
        $row = ['id' => 1, 'trx_id' => 'synthetic-1', 'customer_id' => 7, 'ref_id' => 1,
            'created_at' => '2026-11-22 10:00:00', 'paid_date' => '2026-11-22 10:01:00',
            'status' => 1, 'effective_status' => 1, 'is_claim_coupon' => false, 'nominal' => '102000.00',
            'net_nominal' => '100000.00', 'product_price' => '100000.00', 'admin_fee' => '2000.00',
            'voucher_discount' => '0.00', 'payment_method' => 'BNI', 'product' => 'Paket',
            'product_type' => 'Perdana', 'customer_name' => 'Synthetic customer',
            'customer_email' => 'test@example.test', 'customer_phone' => '08123456789', 'promo_code' => null, 'promo_codes' => []];
        Http::fakeSequence()->push(['status' => true, 'data' => [$row], 'meta' => ['total' => 1, 'last_page' => 1]])
            ->push(['status' => true, 'data' => [array_replace($row, ['status' => 3, 'effective_status' => 3])], 'meta' => ['total' => 1, 'last_page' => 1]]);
        app(TransactionSyncService::class)->sync($this->platform, '2026-11-22', '2026-11-22');
        $this->assertTrue(Transaction::sole()->isSuccessful());
        $snapshot = DashboardSnapshot::factory()->create(['platform_id' => $this->platform->id, 'is_complete' => true, 'payload' => ['original' => 100000]]);
        $before = $snapshot->refresh()->getRawOriginal();
        app(MarkazHistoryDispatcher::class)->dispatch('reconciliation', '2026-11-22', '2026-11-22', dataset: 'transaction');
        $this->work();
        $this->assertFalse(Transaction::sole()->isSuccessful());
        $this->assertSame(3, Transaction::sole()->effective_status);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertSame('success', SyncLog::latest('id')->first()->status);
        $this->assertSame($before, $snapshot->refresh()->getRawOriginal());
        $this->assertDatabaseCount('dashboard_snapshots', 1);
    }
}
