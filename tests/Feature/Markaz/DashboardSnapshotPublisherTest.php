<?php

namespace Tests\Feature\Markaz;

use App\Enums\DashboardDataset;
use App\Exceptions\MarkazApiException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\DashboardSnapshot;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Services\Markaz\DashboardSnapshotPublisher;
use App\Services\Markaz\DownloaderSyncService;
use App\Services\Markaz\MarkazCycleCoverage;
use App\Services\Markaz\MarkazExecutionGuard;
use App\Services\Markaz\TransactionSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

class DashboardSnapshotPublisherTest extends TestCase
{
    use RefreshDatabase;

    private Platform $platform;

    private const DAY = '2026-11-24';

    private const CYCLE = '2026-11-24T14:00:00+07:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::CYCLE));
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database', 'markaz.request_attempts' => 1]);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'test-key', 'expires_at' => now()->addDay()]);
        $this->platform = Platform::factory()->create();
    }

    public function test_jobs_publish_observed_cycle_metrics_and_only_both_datasets_complete_the_cycle(): void
    {
        Http::fakeSequence()->pushResponse(Http::response($this->page([
            $this->row(1, ['created_at' => '2026-11-24 14:03:00', 'paid_date' => '2026-11-24 14:04:00']),
            $this->row(2, ['created_at' => '2026-11-23 23:50:00', 'paid_date' => '2026-11-24 00:10:00', 'customer_id' => 8, 'net_nominal' => 300000]),
            $this->row(3, ['ref_id' => 2]),
            $this->row(4, ['is_claim_coupon' => true, 'nominal' => 0, 'net_nominal' => 0]),
            $this->row(5, ['status' => 0, 'paid_date' => '-']),
        ])))->push(['status' => true, 'data' => ['date' => self::DAY, 'total' => 0, 'is_final' => false]]);
        $this->travel(8)->minutes();
        $this->handle(new SyncMarkazUnit($this->platform->id, 'transaction', '2026-11-23', self::DAY, self::CYCLE, publishSnapshots: true));
        $snapshot = DashboardSnapshot::where('dataset', 'transactions')->sole();
        $methods = DashboardSnapshot::where('dataset', 'payment_methods')->sole();
        $this->assertTrue($methods->is_complete);
        $this->assertSame('14:00', $methods->cutoff_at->format('H:i'));
        $this->assertSame($snapshot->platform_id, $methods->platform_id);
        $this->assertSame(3, $methods->payload['methods'][0]['metrics']['total_transactions']);
        $this->assertSame('14:00', $snapshot->cutoff_at->format('H:i'));
        $this->assertSame('14:08', $snapshot->recorded_at->format('H:i'));
        $this->assertSame(self::DAY, $snapshot->date_from->toDateString());
        $this->assertSame(3, $snapshot->payload['total_checkouts']);
        $this->assertSame(2, $snapshot->payload['purchase_attempts']);
        $this->assertSame(1, $snapshot->payload['success_purchases']);
        $this->assertSame(50, (int) $snapshot->payload['conversion_percentage']);
        $this->assertSame(2, $snapshot->payload['success_payments']);
        $this->assertEquals(480000, $snapshot->payload['revenue']);
        $this->assertSame(2, $snapshot->payload['unique_buyers']);
        $this->assertSame(2, $snapshot->payload['status_breakdown']['success']['count']);
        $this->assertSame(1, $snapshot->payload['claim_status_breakdown']['success']['count']);
        $this->assertSame(1, $snapshot->payload['purchase_status_breakdown']['success']['count']);
        $payload = json_encode($snapshot->payload);
        foreach (['PRIVATE CUSTOMER', 'private@example.test', '08123456789', 'customer_id', 'test-key'] as $private) {
            $this->assertStringNotContainsString($private, $payload);
        }
        $this->assertNull($this->latest());
        $this->handle(new SyncMarkazUnit($this->platform->id, 'downloader', self::DAY, self::DAY, self::CYCLE, publishSnapshots: true));
        $this->assertSame('14:00', $this->latest()?->format('H:i'));
        $downloader = DashboardSnapshot::where('dataset', 'downloaders')->sole();
        $this->assertSame(0, $downloader->payload['total']);
        $this->assertTrue($downloader->is_complete);
        $this->assertFalse($downloader->payload['source_finality'][$this->platform->id][self::DAY]);
    }

    public function test_partial_does_not_publish_and_later_retry_can_complete_without_touching_previous_cycle(): void
    {
        $oldT = $this->snapshot(DashboardDataset::Transactions, '13:00');
        $this->snapshot(DashboardDataset::Downloaders, '13:00');
        $old = $oldT->refresh()->getRawOriginal();
        Http::fakeSequence()->push($this->page([$this->row(1)], 2, 2))->push([], 500)
            ->push($this->page([$this->row(1)], 2, 2))->push($this->page([$this->row(2)], 2, 2));
        try {
            $this->sync(1);
            $this->fail('Expected partial unit.');
        } catch (MarkazApiException) {
            $this->assertSame('partial', SyncLog::sole()->status);
        }
        $this->assertSame(2, DashboardSnapshot::count());
        $this->assertSame('13:00', $this->latest()?->format('H:i'));
        $this->sync(1);
        $this->assertSame(2, DashboardSnapshot::where('dataset', 'transactions')->count());
        $this->assertSame(1, DashboardSnapshot::where('dataset', 'payment_methods')->count());
        // Downloader 14.00 is still missing: a successful transaction retry is not a whole cycle.
        $this->assertSame('13:00', $this->latest()?->format('H:i'));
        $this->assertSame($old, $oldT->refresh()->getRawOriginal());
    }

    public function test_same_cycle_resync_never_rewrites_complete_payload_and_next_cycle_records_correction(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1)]))
            ->push($this->page([$this->row(1, ['status' => 3, 'paid_date' => '-'])]))
            ->push($this->page([$this->row(1, ['status' => 3, 'paid_date' => '-'])]));
        $this->sync();
        $first = DashboardSnapshot::where('dataset', 'transactions')->sole();
        $original = $first->getRawOriginal();
        $this->travel(10)->minutes();
        $this->sync();
        $this->assertSame($original, $first->refresh()->getRawOriginal());
        $this->assertFalse(Transaction::sole()->isSuccessful());
        $this->travel(50)->minutes();
        $this->sync(cycle: '2026-11-24T15:00:00+07:00');
        $this->assertSame(2, DashboardSnapshot::where('dataset', 'transactions')->count());
        $next = DashboardSnapshot::where('dataset', 'transactions')->orderByDesc('cutoff_at')->first();
        $this->assertSame(0, $next->payload['success_payments']);
        $this->assertEquals(0, $next->payload['revenue']);
        $this->assertSame(1, $first->refresh()->payload['success_payments']);
    }

    public function test_complete_snapshot_rejects_model_mutation(): void
    {
        $snapshot = $this->snapshot(DashboardDataset::Downloaders, '13:00');
        $this->expectException(LogicException::class);
        $snapshot->update(['payload' => ['total' => 999], 'is_complete' => false]);
    }

    public function test_late_older_cycle_is_not_reconstructed_after_newer_snapshot_exists(): void
    {
        $this->snapshot(DashboardDataset::Transactions, '15:00');
        $this->travel(1)->hours();
        Http::fake(['*' => Http::response($this->page([$this->row(1)]))]);
        $this->sync();
        $this->assertSame(1, DashboardSnapshot::where('dataset', 'transactions')->count());
        $this->assertSame('15:00', DashboardSnapshot::where('dataset', 'transactions')->sole()->cutoff_at->format('H:i'));
    }

    public function test_empty_success_is_zero_but_single_created_day_does_not_claim_paid_coverage(): void
    {
        Http::fakeSequence()->push($this->page([]))->push($this->page([]));
        $log = app(TransactionSyncService::class)->sync($this->platform, self::DAY, self::DAY,
            onCompleted: fn ($log) => app(DashboardSnapshotPublisher::class)->transactions($log, self::CYCLE));
        $this->assertSame('success', $log->status);
        $this->assertDatabaseCount('dashboard_snapshots', 0);
        $this->sync();
        $this->assertTrue(DashboardSnapshot::where('dataset', 'transactions')->sole()->is_complete);
        $this->assertSame(0, DashboardSnapshot::where('dataset', 'transactions')->sole()->payload['total_checkouts']);
        $this->assertSame(0, DashboardSnapshot::where('dataset', 'transactions')->sole()->payload['success_payments']);
        $this->assertNull(DashboardSnapshot::where('dataset', 'transactions')->sole()->payload['conversion_percentage']);
    }

    public function test_callback_failure_rolls_back_published_snapshots_and_success_status(): void
    {
        Http::fake(['*' => Http::response($this->page([$this->row(1)]))]);
        try {
            app(TransactionSyncService::class)->sync($this->platform, '2026-11-23', self::DAY,
                onCompleted: function ($log) {
                    app(DashboardSnapshotPublisher::class)->transactions($log, self::CYCLE);
                    throw new \RuntimeException('publication failure');
                });
            $this->fail('Expected failed publication.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('publication failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('dashboard_snapshots', 0);
        $this->assertSame('partial', SyncLog::sole()->status);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_publisher_runs_before_releasing_unit_lock(): void
    {
        Http::fake(['*' => Http::response($this->page([$this->row(1)]))]);
        app(TransactionSyncService::class)->sync($this->platform, '2026-11-23', self::DAY,
            onCompleted: function ($log) {
                try {
                    app(MarkazExecutionGuard::class)->unit($this->platform->id, 'transaction', fn () => $this->fail('Lock must still be held.'));
                    $this->fail('Expected busy lock.');
                } catch (MarkazApiException $exception) {
                    $this->assertSame('unit_busy', $exception->reason);
                }
                app(DashboardSnapshotPublisher::class)->transactions($log, self::CYCLE);
            });
        $this->assertSame(1, DashboardSnapshot::where('dataset', 'transactions')->count());
    }

    public function test_partial_log_is_never_accepted_as_complete_by_publisher(): void
    {
        $log = SyncLog::create(['platform_id' => $this->platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'manual',
            'status' => 'partial', 'date_from' => '2026-11-23', 'date_to' => self::DAY, 'started_at' => now(), 'finished_at' => now()]);
        $this->expectException(LogicException::class);
        try {
            app(DashboardSnapshotPublisher::class)->transactions($log, self::CYCLE);
        } finally {
            $this->assertDatabaseCount('dashboard_snapshots', 0);
        }
    }

    public function test_cycle_coverage_requires_every_selected_platform_and_dataset_not_the_minimum_hour(): void
    {
        $other = Platform::factory()->create();
        foreach ([$this->platform, $other] as $platform) {
            foreach (DashboardDataset::cases() as $dataset) {
                $this->snapshot($dataset, '13:00', $platform);
                $snapshot = $this->snapshot($dataset, '14:00', $platform, ! ($platform->id === $other->id && $dataset === DashboardDataset::Downloaders));
                if (! $snapshot->is_complete) {
                    $partial = $snapshot;
                }
            }
        }
        $coverage = app(MarkazCycleCoverage::class);
        $this->assertSame('14:00', $this->latest()?->format('H:i'));
        $this->assertSame('13:00', $coverage->latestComplete([$this->platform->id, $other->id], self::DAY, self::DAY)?->format('H:i'));
        $partial->update(['is_complete' => true]);
        $this->assertSame('14:00', $coverage->latestComplete([$this->platform->id, $other->id, $other->id], self::DAY, self::DAY)?->format('H:i'));
        $this->assertNull($coverage->latestComplete([], self::DAY, self::DAY));
        $this->assertNull($coverage->latestComplete([$this->platform->id], '2026-11-23', '2026-11-23'));
    }

    public function test_incomplete_downloader_response_does_not_publish_and_does_not_erase_old_cycle(): void
    {
        $this->snapshot(DashboardDataset::Downloaders, '13:00');
        Http::fake(['*' => Http::response(['status' => true, 'data' => []])]);
        try {
            app(DownloaderSyncService::class)->sync($this->platform, '2026-11-23', self::DAY,
                onCompleted: fn ($result) => app(DashboardSnapshotPublisher::class)->downloaders($result, self::CYCLE));
            $this->fail('Expected incomplete downloader range.');
        } catch (MarkazApiException) {
            $this->assertSame('failed', SyncLog::sole()->status);
        }
        $this->assertSame(1, DashboardSnapshot::count());
        $this->assertSame('13:00', DashboardSnapshot::sole()->cutoff_at->format('H:i'));
    }

    public function test_no_common_cycle_across_datasets_is_unavailable_even_if_each_has_a_complete_hour(): void
    {
        $this->snapshot(DashboardDataset::Transactions, '14:00');
        $this->snapshot(DashboardDataset::Downloaders, '13:00');
        $this->assertNull($this->latest());
        $this->assertSame('14:00', app(MarkazCycleCoverage::class)
            ->latestComplete([$this->platform->id], self::DAY, self::DAY, [DashboardDataset::Transactions])?->format('H:i'));
    }

    public function test_unknown_purchase_and_claim_statuses_keep_conversion_and_status_totals_separate(): void
    {
        Http::fake(['*' => Http::response($this->page([
            $this->row(1, ['status' => null, 'paid_date' => null]),
            $this->row(2, ['status' => null, 'paid_date' => null, 'is_claim_coupon' => true, 'nominal' => 0, 'net_nominal' => 0]),
        ]))]);
        $this->sync();
        $payload = DashboardSnapshot::where('dataset', 'transactions')->sole()->payload;
        $this->assertSame(2, $payload['total_checkouts']);
        $this->assertSame(1, $payload['purchase_attempts']);
        $this->assertSame(1, $payload['unknown_status_count']);
        $this->assertSame(1, $payload['unknown_claim_count']);
        $this->assertSame(2, $payload['unknown_total_status_count']);
        $this->assertTrue($payload['is_provisional']);
    }

    public function test_legacy_rows_without_net_nominal_use_their_nominal_in_a_complete_snapshot(): void
    {
        Transaction::factory()->for($this->platform)->create([
            'markaz_created_at' => self::DAY.' 09:00:00',
            'paid_date' => self::DAY,
            'paid_time' => '09:05:00',
            'nominal' => 184000,
            'admin_fee' => 4000,
            'net_nominal' => 180000,
        ]);
        Transaction::factory()->for($this->platform)->create([
            'markaz_created_at' => self::DAY.' 10:00:00',
            'paid_date' => self::DAY,
            'paid_time' => '10:00:00',
            'nominal' => 150000,
            'admin_fee' => 0,
            'net_nominal' => null,
        ]);
        Transaction::factory()->for($this->platform)->create([
            'markaz_created_at' => self::DAY.' 11:00:00',
            'source_status' => 0,
            'paid_date' => null,
            'paid_time' => null,
            'nominal' => 90000,
            'admin_fee' => 0,
            'net_nominal' => null,
        ]);
        Http::fake(['*' => Http::response($this->page([]))]);
        $this->sync();

        $snapshot = DashboardSnapshot::where('dataset', 'transactions')->sole();
        $this->assertTrue($snapshot->is_complete);
        $this->assertEquals(330000.0, $snapshot->payload['revenue']);
        $this->assertEquals(334000.0, $snapshot->payload['status_breakdown']['success']['nominal']);
        $this->assertEquals(330000.0, $snapshot->payload['status_breakdown']['success']['net_nominal']);
        $this->assertEquals(330000.0, $snapshot->payload['purchase_status_breakdown']['success']['net_nominal']);
        $this->assertEquals(90000.0, $snapshot->payload['status_breakdown']['pending']['nominal']);
        $this->assertEquals(90000.0, $snapshot->payload['status_breakdown']['pending']['net_nominal']);
    }

    public function test_publisher_can_promote_partial_placeholder_but_never_overwrite_a_complete_one(): void
    {
        $partial = $this->snapshot(DashboardDataset::Transactions, '14:00', complete: false);
        Http::fake(['*' => Http::response($this->page([$this->row(1)]))]);
        $this->sync();
        $this->assertSame(1, DashboardSnapshot::where('dataset', 'transactions')->count());
        $this->assertSame($partial->id, DashboardSnapshot::where('dataset', 'transactions')->sole()->id);
        $this->assertTrue($partial->refresh()->is_complete);
        $this->assertSame(1, $partial->payload['total_checkouts']);
    }

    private function latest(): ?CarbonImmutable
    {
        return app(MarkazCycleCoverage::class)->latestComplete([$this->platform->id], self::DAY, self::DAY);
    }

    private function sync(int $perPage = 1000, string $cycle = self::CYCLE): SyncLog
    {
        return app(TransactionSyncService::class)->sync($this->platform, '2026-11-23', self::DAY, perPage: $perPage,
            onCompleted: fn ($log) => app(DashboardSnapshotPublisher::class)->transactions($log, $cycle));
    }

    private function handle(SyncMarkazUnit $job): void
    {
        $job->handle(app(TransactionSyncService::class), app(DownloaderSyncService::class), app(MarkazExecutionGuard::class));
    }

    private function snapshot(DashboardDataset $dataset, string $hour, ?Platform $platform = null, bool $complete = true): DashboardSnapshot
    {
        return DashboardSnapshot::factory()->create(['platform_id' => ($platform ?? $this->platform)->id, 'dataset' => $dataset,
            'date_from' => self::DAY, 'date_to' => self::DAY, 'cutoff_at' => self::DAY.' '.$hour.':00',
            'is_complete' => $complete]);
    }

    private function row(int $id, array $changes = []): array
    {
        return array_replace([
            'id' => $id, 'trx_id' => 'order-'.$id, 'ref_id' => $id, 'customer_id' => 7,
            'created_at' => '2026-11-24 10:00:00', 'paid_date' => '2026-11-24 10:05:00',
            'status' => 1, 'effective_status' => null, 'is_claim_coupon' => false,
            'nominal' => 182000, 'net_nominal' => 180000, 'product_price' => 200000, 'admin_fee' => 2000, 'voucher_discount' => 20000,
            'promo_code' => null, 'promo_codes' => [], 'customer_name' => 'PRIVATE CUSTOMER',
            'customer_email' => 'private@example.test', 'customer_phone' => '08123456789',
        ], $changes);
    }

    private function page(array $rows, ?int $total = null, int $pages = 1): array
    {
        return ['status' => true, 'data' => $rows, 'meta' => ['total' => $total ?? count($rows), 'last_page' => $pages]];
    }
}
