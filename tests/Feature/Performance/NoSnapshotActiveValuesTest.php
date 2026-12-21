<?php

namespace Tests\Feature\Performance;

use App\Models\Account;
use App\Models\Platform;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Without any snapshot yet the active side still shows the stored numbers (provisional),
 * and the comparison side keeps its equal-verified-cutoff rule (unavailable without coverage).
 */
class NoSnapshotActiveValuesTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-11-11T14:30:00+07:00';

    private Platform $platformA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->platformA = Platform::factory()->create(['slug' => 'app-a', 'name' => 'App A']);
        $this->travelTo(CarbonImmutable::parse(self::NOW));

        Transaction::factory()->forPlatform($this->platformA)->create([
            'markaz_customer_id' => 4242,
            'markaz_ref_id' => null,
            'markaz_created_at' => '2026-11-08 09:00:00',
            'markaz_paid_at' => '2026-11-08 09:10:00',
            'paid_date' => '2026-11-08',
            'paid_time' => '09:10:00',
            'source_status' => 'Success',
            'effective_status' => null,
            'is_claim_coupon' => false,
            'nominal' => 103000,
            'admin_fee' => 3000,
            'net_nominal' => 100000,
        ]);
    }

    public function test_the_active_side_reports_the_stored_numbers_as_partial_when_no_snapshot_exists(): void
    {
        $manager = Account::where('username', 'admin')->first();
        $query = 'platforms[]=app-a&preset=date_range&date_from=2026-11-08&date_to=2026-11-10';

        $summary = $this->actingAs($manager)->getJson('/api/performance/summary?'.$query);
        $metrics = $summary->json('data.sales_summary.metrics');

        $this->assertSame('partial', $metrics[0]['active']['availability'], 'omzet');
        $this->assertSame('partial', $metrics[2]['active']['availability'], 'transaksi');
        $this->assertSame('partial', $metrics[4]['active']['availability'], 'konversi');
        $this->assertSame('unavailable', $metrics[0]['comparison']['availability'], 'no verified comparison bound');

        $methods = $this->actingAs($manager)->getJson('/api/performance/payment-methods?'.$query);
        $this->assertSame('partial', $methods->json('data.method_comparison.active.availability'));

        $status = $this->actingAs($manager)->getJson('/api/performance/transaction-statuses?'.$query);
        $this->assertSame('partial', $status->json('data.active.availability'));

        $types = $this->actingAs($manager)->getJson('/api/performance/product-types?'.$query);
        $this->assertSame('partial', $types->json('data.active.availability'));

        $products = $this->actingAs($manager)->getJson('/api/performance/products?'.$query);
        $this->assertSame('partial', $products->json('data.active.availability'));

        $hours = $this->actingAs($manager)->getJson('/api/performance/purchase-times?'.$query);
        $this->assertSame('partial', $hours->json('data.hourly.active.availability'));

        $contribution = $this->actingAs($manager)->getJson('/api/performance/platform-contribution/transaction-metrics?'.$query);
        $this->assertSame('partial', $contribution->json('data.period.active.availability'));
    }

    public function test_the_active_side_stays_unavailable_when_no_stored_numbers_exist(): void
    {
        $manager = Account::where('username', 'admin')->first();
        $query = 'platforms[]=app-a&preset=date_range&date_from=2026-12-01&date_to=2026-12-03';

        $summary = $this->actingAs($manager)->getJson('/api/performance/summary?'.$query);
        $this->assertSame('unavailable', $summary->json('data.sales_summary.metrics.0.active.availability'));
    }
}
