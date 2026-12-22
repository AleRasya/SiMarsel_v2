<?php

namespace Tests\Feature\Performance;

use App\Enums\MarkazTransactionStatus;
use App\Models\Account;
use App\Models\DashboardSnapshot;
use App\Models\Platform;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PR #235 review: the main numbers follow the latest stored state, while the change percentages use the same
 * verified cutoff on both sides, so a payment recorded after the cutoff reaches the main number without moving
 * the equivalent-hour percentage.
 */
class Review235ChangeBoundTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Platform $platformA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->first();
        $this->platformA = Platform::factory()->create(['slug' => 'app-a', 'name' => 'App A']);

        $this->travelTo(CarbonImmutable::parse('2026-11-11T15:53:00+07:00'));
    }

    public function test_a_post_cutoff_payment_keeps_the_omzet_but_not_the_equivalent_hour_change(): void
    {
        $this->coverage('2026-11-11', '2026-11-11', '2026-11-11 15:00:00');
        $this->coverage('2026-11-10', '2026-11-10', '2026-11-10 15:00:00', [
            'revenue' => 100000, 'success_payments' => 1, 'total_checkouts' => 1,
            'purchase_attempts' => 1, 'success_purchases' => 1, 'claim_checkouts' => 0,
        ]);

        $this->transaction('2026-11-11 09:00:00', '2026-11-11 09:10:00', 100000);
        $this->transaction('2026-11-11 15:30:00', '2026-11-11 15:40:00', 100000);
        $this->transaction('2026-11-10 09:00:00', '2026-11-10 09:10:00', 100000);

        $metrics = $this->metrics($this->summary('platforms[]=app-a&preset=today'));

        $this->assertSame(200000.0, (float) $metrics['revenue']['active']['value'], 'the main Omzet reads the latest stored state');
        $this->assertSame('partial', $metrics['revenue']['active']['availability']);
        $this->assertSame(100000.0, (float) $metrics['revenue']['change']['active_value'], 'the change side stops at the verified cutoff');
        $this->assertSame(100000.0, (float) $metrics['revenue']['change']['comparison_value']);
        $this->assertSame(0.0, (float) $metrics['revenue']['change']['value']);
    }

    private function transaction(string $createdAt, ?string $paidAt, float $netNominal): Transaction
    {
        $paid = CarbonImmutable::parse($paidAt);

        return Transaction::factory()->forPlatform($this->platformA)->create([
            'markaz_customer_id' => fake()->unique()->numberBetween(1, 999999),
            'markaz_created_at' => $createdAt,
            'markaz_paid_at' => $paidAt,
            'paid_date' => $paid->toDateString(),
            'paid_time' => $paid->format('H:i:s'),
            'source_status' => MarkazTransactionStatus::Success->value,
            'effective_status' => null,
            'is_claim_coupon' => false,
            'nominal' => $netNominal,
            'net_nominal' => $netNominal,
        ]);
    }

    private function coverage(string $from, string $to, string $cutoffAt, array $payload = []): void
    {
        DashboardSnapshot::factory()->for($this->platformA)->create([
            'date_from' => $from,
            'date_to' => $to,
            'cutoff_at' => $cutoffAt,
            'is_complete' => true,
            'payload' => $payload,
            'recorded_at' => $cutoffAt,
        ]);
    }

    private function summary(string $query): array
    {
        return $this->actingAs($this->manager)->getJson('/api/performance/summary?'.$query)->assertOk()->json('data.sales_summary');
    }

    private function metrics(array $summary): array
    {
        return array_column($summary['metrics'], null, 'key');
    }
}
