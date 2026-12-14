<?php

namespace Tests\Feature\Markaz;

use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\Transaction;
use App\Repositories\PromoAnalysisRepository;
use App\Repositories\UnregisteredPromoCodeRepository;
use App\Services\Markaz\TransactionSyncService;
use App\Support\PerformanceFilter;
use App\Support\PromoAnalysisFilter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarkazGroupPromoTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_buyer_drives_promo_metrics_and_usages_while_member_source_is_kept(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 14:00:00', 'Asia/Jakarta'));
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database']);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'synthetic', 'expires_at' => now()->addDay()]);
        $platform = Platform::factory()->create();
        $buyer = ['id' => 1, 'trx_id' => 'synthetic-1', 'customer_id' => 7, 'ref_id' => 1,
            'created_at' => '2026-11-25 10:00:00', 'paid_date' => '2026-11-25 10:01:00', 'status' => 1,
            'effective_status' => 1, 'is_claim_coupon' => false, 'nominal' => '300000.00', 'net_nominal' => '300000.00',
            'product_price' => '300000.00', 'admin_fee' => '0.00', 'voucher_discount' => '0.00',
            'product' => 'Paket', 'product_type' => 'Perdana', 'payment_method' => 'BNI', 'promo_code' => 'BUYER', 'promo_codes' => ['BUYER']];
        $member = array_replace($buyer, ['id' => 2, 'trx_id' => 'synthetic-2', 'customer_id' => 8, 'nominal' => '0.00', 'net_nominal' => '0.00', 'promo_code' => 'MEMBER', 'promo_codes' => ['MEMBER']]);
        Http::fake(['*' => Http::response(['status' => true, 'data' => [$buyer, $member], 'meta' => ['total' => 2, 'last_page' => 1]])]);
        $sync = app(TransactionSyncService::class);
        $sync->sync($platform, '2026-11-25', '2026-11-25');
        $sync->sync($platform, '2026-11-25', '2026-11-25');
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('transaction_promo_codes', 1);
        $this->assertSame(['MEMBER'], Transaction::where('markaz_transaction_id', 2)->sole()->promo_code);
        $filter = new PromoAnalysisFilter(PerformanceFilter::dateRange(now()->toImmutable()->startOfDay(), now()->toImmutable()->startOfDay()));
        $totals = app(PromoAnalysisRepository::class)->transactionTotals($filter);
        $this->assertSame(1, $totals['promo_transactions']);
        $this->assertEquals(300000, $totals['promo_revenue']);
        $this->assertSame(1, app(PromoAnalysisRepository::class)->countUsedCodes($filter));
        $this->assertSame(1, Transaction::promoAnalyzable()->count());
        // Even old member usage rows are excluded by the shared promo query scope.
        $legacy = Transaction::where('markaz_transaction_id', 1)->sole()->promoCodeUsages()->sole()->replicate();
        $legacy->transaction_id = Transaction::where('markaz_transaction_id', 2)->value('id');
        $legacy->save();
        $this->assertSame(1, app(PromoAnalysisRepository::class)->transactionTotals($filter)['promo_transactions']);
        $alert = app(UnregisteredPromoCodeRepository::class)->paginate(null, $platform->id, 20);
        $this->assertSame(1, $alert->total());
        $this->assertEquals(1, $alert->items()[0]->usages_count);
    }

    public function test_orphan_group_member_is_not_substituted_as_buyer(): void
    {
        $platform = Platform::factory()->create();
        Transaction::factory()->for($platform)->create(['markaz_transaction_id' => 2, 'markaz_ref_id' => 1, 'source_status' => 1, 'effective_status' => null, 'promo_code' => ['MEMBER']]);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('transaction_promo_codes', 0);
        $this->assertSame(0, Transaction::promoAnalyzable()->count());
    }
}
