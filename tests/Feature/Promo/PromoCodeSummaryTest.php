<?php

namespace Tests\Feature\Promo;

use App\Enums\MarkazTransactionStatus;
use App\Models\Account;
use App\Models\Funnel;
use App\Models\Platform;
use App\Models\PromoCode;
use App\Models\PromoSource;
use App\Models\Transaction;
use App\Services\PromoCodeService;
use App\Support\PromoCodeGroup;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PromoCodeSummaryTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/promo-analysis/codes';

    private const DETAIL_URL = '/api/promo-analysis/codes/usages';

    private const SEPTEMBER = '?year=2026&month=9';

    private Account $manager;

    private Platform $jadiasn;

    private Platform $cerebrum;

    private PromoCode $appCode;

    protected function setUp(): void
    {
        parent::setUp();

        // Codes are registered before the transactions, so the transactions get their metadata snapshot.
        $this->travelTo(CarbonImmutable::create(2026, 8, 1, 8));
        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->first();
        $this->jadiasn = Platform::factory()->create(['slug' => 'jadiasn', 'name' => 'JADIASN']);
        $this->cerebrum = Platform::factory()->create(['slug' => 'cerebrum', 'name' => 'CEREBRUM']);
    }

    private function register(string $code, string $funnel, string $source): PromoCode
    {
        return app(PromoCodeService::class)->register(
            $this->jadiasn->id,
            $code,
            Funnel::where('name', $funnel)->value('id'),
            PromoSource::where('name', $source)->value('id'),
        );
    }

    /**
     * @param  list<string>|null  $codes
     */
    private function transaction(?array $codes, float $nominal, string $paidDate, string $paidTime = '10:00:00', ?Platform $platform = null): Transaction
    {
        return Transaction::factory()->for($platform ?? $this->jadiasn)->create([
            'paid_date' => $paidDate,
            'paid_time' => $paidTime,
            'promo_code' => $codes,
            'nominal' => $nominal,
            'net_nominal' => $nominal,
        ]);
    }

    /**
     * September 2026: 6 transactions (2.100.000) with 7 code usages.
     */
    private function seedCodeData(): void
    {
        $this->appCode = $this->register('APP26', 'Aplikasi', 'Instagram');
        $this->register('RESELLER01', 'Sales', 'Reseller');

        $this->transaction(['APP26'], 100000, '2026-09-05');
        // Two codes: one usage each; the main code gets Rp0 and the second code the full nominal.
        $this->transaction(['APP26', 'RESELLER01'], 200000, '2026-09-10', '09:00:00');
        $this->transaction(['', 'RESELLER01'], 300000, '2026-09-10', '11:00:00');
        // The same unregistered code twice in one transaction: two usages of one transaction.
        $this->transaction(['UNREG26', ' unreg26 '], 400000, '2026-09-12');
        $this->transaction(['UNREG26'], 500000, '2026-09-12', platform: $this->cerebrum);
        $this->transaction(null, 600000, '2026-09-20');
    }

    private function summary(string $query = self::SEPTEMBER): array
    {
        return $this->actingAs($this->manager)->getJson(self::URL.$query)->assertOk()->json();
    }

    private function detail(string $code, ?Platform $platform = null, string $query = self::SEPTEMBER): array
    {
        return $this->actingAs($this->manager)
            ->getJson(self::DETAIL_URL.$query.'&platform_id='.($platform ?? $this->jadiasn)->id.'&code='.urlencode($code))
            ->assertOk()
            ->json();
    }

    /**
     * @return list<array{0: string, 1: string, 2: int, 3: int|float, 4: int|float}> [code, platform, usages, revenue, contribution]
     */
    private function rows(array $summary): array
    {
        return array_map(fn (array $row) => [$row['code'], $row['platform']['slug'], $row['usages'], $row['revenue'], $row['contribution_percentage']], $summary['data']);
    }

    public function test_guest_cannot_view_the_code_summary_or_detail(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::DETAIL_URL)->assertUnauthorized();
    }

    public function test_usages_and_attributed_revenue_per_code(): void
    {
        $this->seedCodeData();

        $summary = $this->summary();

        // Sorted by revenue by default, then by code.
        $this->assertEquals([
            ['RESELLER01', 'jadiasn', 2, 500000, 23.81],
            ['UNREG26', 'cerebrum', 1, 500000, 23.81],
            ['UNREG26', 'jadiasn', 2, 400000, 19.05],
            ['APP26', 'jadiasn', 2, 100000, 4.76],
        ], $this->rows($summary));

        $this->assertEquals(['transactions' => 6, 'revenue' => 2100000, 'usages' => 7, 'code_revenue' => 1500000], $summary['totals']);
        $this->assertSame(4, $summary['meta']['total']);

        $app = $summary['data'][3];
        $this->assertSame([true, $this->appCode->id, ['APP26']], [$app['is_registered'], $app['promo_code_id'], $app['raw_codes']]);
        $this->assertSame(
            [['id' => Funnel::where('name', 'Aplikasi')->value('id'), 'name' => 'Aplikasi'], ['id' => PromoSource::where('name', 'Instagram')->value('id'), 'name' => 'Instagram']],
            [$app['funnel'], $app['source']],
        );
        $this->assertSame(['platform_id' => $this->jadiasn->id, 'code' => 'APP26'], Arr::except($app['detail'], 'group'));
        $this->assertSame([
            'funnel_id' => Funnel::where('name', 'Aplikasi')->value('id'), 'funnel_name' => 'Aplikasi',
            'source_id' => PromoSource::where('name', 'Instagram')->value('id'), 'source_name' => 'Instagram',
        ], PromoCodeGroup::decode($app['detail']['group']));
        $this->assertArrayNotHasKey('type', $app);

        // Unregistered codes stay in the rekap, with every raw value Markaz sent.
        $unregistered = $summary['data'][2];
        $this->assertSame([false, null, [' unreg26 ', 'UNREG26'], null, null], [
            $unregistered['is_registered'], $unregistered['promo_code_id'], $unregistered['raw_codes'], $unregistered['funnel'], $unregistered['source'],
        ]);
    }

    public function test_a_code_is_split_by_the_metadata_snapshot_of_each_usage(): void
    {
        // Each usage keeps the master metadata of the moment it was first processed.
        $this->seedCodeData();
        $this->travelTo(CarbonImmutable::create(2026, 9, 15, 8));
        app(PromoCodeService::class)->updateMetadata($this->appCode, Funnel::where('name', 'Marketing')->value('id'), $this->appCode->source_id);
        $this->transaction(['APP26'], 50000, '2026-09-20');

        $app = collect($this->summary(self::SEPTEMBER.'&search=app26')['data'])
            ->map(fn (array $row) => [$row['funnel']['name'], $row['usages'], $row['revenue']])
            ->sortBy(0)
            ->values()
            ->all();

        $this->assertEquals([['Aplikasi', 2, 100000], ['Marketing', 1, 50000]], $app);
    }

    public function test_each_classification_row_opens_its_own_detail(): void
    {
        $this->seedCodeData();
        $this->travelTo(CarbonImmutable::create(2026, 9, 15, 8));
        app(PromoCodeService::class)->updateMetadata($this->appCode, Funnel::where('name', 'Marketing')->value('id'), $this->appCode->source_id);
        $this->transaction(['APP26'], 50000, '2026-09-20');

        $rows = collect($this->summary(self::SEPTEMBER.'&search=app26')['data'])->keyBy('funnel.name');
        $this->assertNotSame($rows['Aplikasi']['detail']['group'], $rows['Marketing']['detail']['group']);

        foreach (['Aplikasi' => [2, 100000, ['2026-09-10', '2026-09-05']], 'Marketing' => [1, 50000, ['2026-09-20']]] as $funnel => [$usages, $revenue, $dates]) {
            $row = $rows[$funnel];
            $detail = $this->detail('APP26', query: self::SEPTEMBER.'&group='.$row['detail']['group']);

            // The detail of a row always has the usages and revenue of that row, and only its classification.
            $this->assertEquals([$row['usages'], $row['revenue']], [$detail['totals']['usages'], $detail['totals']['revenue']]);
            $this->assertEquals([$usages, $revenue], [$detail['totals']['usages'], $detail['totals']['revenue']]);
            $this->assertSame($dates, array_column($detail['data'], 'date'));
            $this->assertSame($funnel, $detail['code']['funnel']['name']);
            $this->assertSame($row['detail']['group'], $detail['code']['group']);
        }

        // Without a group the detail shows every usage of the code (used by the Top 5).
        $this->assertEquals(['transactions' => 3, 'usages' => 3, 'revenue' => 150000], $this->detail('APP26')['totals']);

        $this->getJson(self::DETAIL_URL.'?platform_id='.$this->jadiasn->id.'&code=APP26&group=not-a-group')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['group' => 'Grup klasifikasi tidak valid. Buka detail dari baris rekap kode promo.']);
    }

    public function test_anomalous_transactions_are_left_out_of_the_rekap_and_detail(): void
    {
        $this->seedCodeData();
        $transaction = $this->transaction(['APP26'], 70000, '2026-09-25');
        // An invalid payload keeps the earlier valid usage, but the transaction leaves every promo aggregate.
        $transaction->update(['promo_code' => ['APP26', 'RESELLER01', 'EXTRA']]);
        $this->assertTrue($transaction->fresh()->promo_code_anomaly);

        $summary = $this->summary();
        $this->assertEquals([2, 100000], array_slice(collect($this->rows($summary))->firstWhere(0, 'APP26'), 2, 2));
        $this->assertEquals(['transactions' => 6, 'revenue' => 2100000, 'usages' => 7, 'code_revenue' => 1500000], $summary['totals']);
        $this->assertEquals(['transactions' => 2, 'usages' => 2, 'revenue' => 100000], $this->detail('APP26')['totals']);
    }

    public function test_rekap_follows_the_dev_snapshot_rules_for_labels_empty_metadata_and_failed_status(): void
    {
        $this->seedCodeData();
        // A registered code with intentionally empty metadata stays registered, without funnel or source.
        app(PromoCodeService::class)->register($this->jadiasn->id, 'EMPTY26');
        $this->transaction(['EMPTY26'], 80000, '2026-09-22');
        // A transaction that turns failed keeps its usage history but leaves the analysis.
        $this->transaction(['APP26'], 90000, '2026-09-23')->update([
            'source_status' => MarkazTransactionStatus::Failed->value,
        ]);

        // Deleting the source keeps its snapshot name on the usages.
        $instagram = PromoSource::where('name', 'Instagram')->first();
        $this->appCode->update(['source_id' => null]);
        $instagram->delete();

        $rows = collect($this->summary()['data'])->keyBy('code');

        $this->assertSame([true, null, null, 1, 80000], [
            $rows['EMPTY26']['is_registered'], $rows['EMPTY26']['funnel'], $rows['EMPTY26']['source'], $rows['EMPTY26']['usages'], (int) $rows['EMPTY26']['revenue'],
        ]);
        $this->assertSame(['id' => null, 'name' => 'Instagram'], $rows['APP26']['source']);
        $this->assertSame([2, 100000], [$rows['APP26']['usages'], (int) $rows['APP26']['revenue']]);
    }

    public function test_renaming_a_master_updates_labels_without_splitting_the_group(): void
    {
        $this->seedCodeData();
        $aplikasi = Funnel::where('name', 'Aplikasi')->first();
        $reseller = PromoSource::where('name', 'Reseller')->first();
        $aplikasi->update(['name' => 'Aplikasi Mobile']);
        $reseller->update(['name' => 'Mitra Reseller']);

        $this->transaction(['APP26'], 50000, '2026-09-24');
        $rows = collect($this->summary()['data']);
        $this->assertCount(1, $rows->where('code', 'APP26'));
        $rows = $rows->keyBy('code');
        $this->assertSame(3, $rows['APP26']['usages']);
        $this->assertDatabaseHas('transaction_promo_codes', [
            'code_snapshot' => 'APP26', 'funnel_name_snapshot' => 'Aplikasi',
        ]);

        $this->assertSame(['id' => $aplikasi->id, 'name' => 'Aplikasi Mobile'], $rows['APP26']['funnel']);
        $this->assertSame(['id' => $reseller->id, 'name' => 'Mitra Reseller'], $rows['RESELLER01']['source']);

        $detail = $this->detail('APP26', query: self::SEPTEMBER.'&group='.$rows['APP26']['detail']['group']);
        $transactions = array_merge(...array_column($detail['data'], 'transactions'));
        $this->assertSame(['Aplikasi Mobile'], array_values(array_unique(array_map(fn (array $row) => $row['funnel']['name'], $transactions))));
        $this->assertSame('Aplikasi Mobile', $detail['code']['funnel']['name']);

        // Older usages without a saved name also use the current master name.
        DB::table('transaction_promo_codes')->where('code_snapshot', 'RESELLER01')->update(['source_name_snapshot' => null]);
        $this->assertSame('Mitra Reseller', collect($this->summary()['data'])->firstWhere('code', 'RESELLER01')['source']['name']);
    }

    public function test_sorting_and_pagination(): void
    {
        $this->seedCodeData();

        $this->assertSame(
            ['APP26', 'RESELLER01', 'UNREG26', 'UNREG26'],
            array_column($this->summary(self::SEPTEMBER.'&sort=code&direction=asc')['data'], 'code'),
        );
        $this->assertSame(['cerebrum', 'jadiasn'], array_map(
            fn (array $row) => $row['platform']['slug'],
            array_slice($this->summary(self::SEPTEMBER.'&sort=code&direction=asc')['data'], 2),
        ));
        $this->assertSame(['APP26', 'UNREG26'], array_column($this->summary(self::SEPTEMBER.'&sort=revenue&direction=asc&per_page=2')['data'], 'code'));
        $this->assertSame('RESELLER01', $this->summary(self::SEPTEMBER.'&sort=source&direction=desc')['data'][0]['code']);

        $page = $this->summary(self::SEPTEMBER.'&per_page=3&page=2');
        $this->assertSame([['APP26'], 2, 4], [array_column($page['data'], 'code'), $page['meta']['current_page'], $page['meta']['total']]);

        $this->actingAs($this->manager)->getJson(self::URL.'?sort=type')
            ->assertUnprocessable()->assertJsonValidationErrors(['sort' => 'Urutan tidak valid.']);
        $this->getJson(self::URL.'?per_page=101')
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page' => 'Jumlah per halaman harus di antara 1 dan 100.']);
    }

    public function test_search_and_shared_filters_apply(): void
    {
        $this->seedCodeData();

        // Only matching codes; the share still uses every filtered transaction's revenue.
        $this->assertEquals(
            [['UNREG26', 'cerebrum', 1, 500000, 55.56], ['UNREG26', 'jadiasn', 2, 400000, 44.44]],
            $this->rows($this->summary(self::SEPTEMBER.'&search=unreg')),
        );
        $this->assertSame([['UNREG26', 'cerebrum']], array_map(
            fn (array $row) => [$row['code'], $row['platform']['slug']],
            $this->summary(self::SEPTEMBER.'&platforms[]=cerebrum')['data'],
        ));
        $this->assertSame(0, $this->summary('?year=2026&month=10')['meta']['total']);
        $this->assertTrue($this->summary('?year=2026&month=10')['is_empty']);
        $this->getJson(self::URL.'?years[]=2026')->assertUnprocessable()->assertJsonValidationErrors('years');
    }

    public function test_detail_lists_the_transactions_of_a_code_grouped_per_date(): void
    {
        $this->seedCodeData();

        $detail = $this->detail('RESELLER01');

        $this->assertSame(
            ['code' => 'RESELLER01', 'is_registered' => true, 'platform' => ['id' => $this->jadiasn->id, 'slug' => 'jadiasn', 'name' => 'JADIASN'], 'funnel' => null, 'source' => null, 'group' => null],
            $detail['code'],
        );
        $this->assertEquals(['transactions' => 2, 'usages' => 2, 'revenue' => 500000], $detail['totals']);
        $this->assertCount(1, $detail['data']);

        $day = $detail['data'][0];
        $this->assertEquals(['2026-09-10', 2, 2, 500000], [$day['date'], $day['transactions_count'], $day['usages'], $day['revenue']]);

        // Newest transaction first; both have the reseller code in position 2, so it gets the full nominal.
        $this->assertEquals([
            ['11:00:00', [2], ['RESELLER01'], 1, 300000, 300000],
            ['09:00:00', [2], ['RESELLER01'], 1, 200000, 200000],
        ], array_map(fn (array $row) => [$row['paid_time'], $row['code_positions'], $row['raw_codes'], $row['usages'], $row['revenue'], $row['transaction_nominal']], $day['transactions']));
        $this->assertSame(['Sales', 'Reseller', 'JADIASN'], [$day['transactions'][0]['funnel']['name'], $day['transactions'][0]['source']['name'], $day['transactions'][0]['platform']['name']]);
        $this->assertMatchesRegularExpression('/^markaz-\d+$/', $day['transactions'][0]['trx_id']);
    }

    public function test_detail_identifies_distinct_transactions_with_the_same_order_number(): void
    {
        $first = $this->transaction(['HEMAT'], 100000, '2026-09-10', '09:00:00');
        $second = $this->transaction(['HEMAT'], 150000, '2026-09-10', '10:00:00');
        $first->update(['trx_id' => 'ORD-123']);
        $second->update(['trx_id' => 'ORD-123']);

        $rows = $this->detail('HEMAT')['data'][0]['transactions'];

        $this->assertSame([$second->id, $first->id], array_column($rows, 'transaction_id'));
        $this->assertSame(['ORD-123', 'ORD-123'], array_column($rows, 'trx_id'));
        $this->assertEquals([150000, 100000], array_column($rows, 'revenue'));
    }

    public function test_detail_accepts_a_long_code_from_the_recap(): void
    {
        $code = str_repeat('A', 120);
        $transaction = $this->transaction([$code], 100000, '2026-09-10');
        $this->assertSame($code, $this->summary()['data'][0]['code']);

        $detail = $this->detail($code);

        $this->assertSame($transaction->id, $detail['data'][0]['transactions'][0]['transaction_id']);
    }

    public function test_promo_search_treats_wildcard_characters_as_literals(): void
    {
        foreach (['UTBK_5', 'UTBKX5', 'SALE%OFF', 'SALEXOFF'] as $code) {
            $this->register($code, 'Sales', 'Reseller');
            $this->transaction([$code], 100000, '2026-09-10');
            $this->transaction([$code], 100000, '2026-09-10', platform: $this->cerebrum);
        }

        foreach (['UTBK_5', 'SALE%OFF'] as $code) {
            $search = http_build_query(['search' => $code]);
            $this->assertSame([$code, $code], array_column($this->summary(self::SEPTEMBER.'&'.$search)['data'], 'code'));
            foreach (['/api/promo-codes', '/api/promo-codes/unregistered'] as $url) {
                $rows = $this->actingAs($this->manager)->getJson($url.'?'.$search)->assertOk()->json('data');
                $this->assertSame([$code], array_column($rows, 'code'));
            }
        }

        $this->assertCount(4, $this->summary(self::SEPTEMBER.'&search=UTBK')['data']);
    }

    public function test_detail_opens_recap_group_with_long_unicode_names(): void
    {
        $funnel = Funnel::factory()->create(['name' => str_repeat('É', 100)]);
        $source = PromoSource::factory()->create(['name' => str_repeat('À', 100)]);
        app(PromoCodeService::class)->register($this->jadiasn->id, 'HEMAT', $funnel->id, $source->id);
        $transaction = $this->transaction(['HEMAT'], 100000, '2026-09-10');
        $group = $this->summary()['data'][0]['detail']['group'];
        $legacy = rtrim(strtr(base64_encode(json_encode([$funnel->id, $funnel->name, $source->id, $source->name])), '+/', '-_'), '=');

        $this->assertLessThan(strlen($legacy), strlen($group));
        $this->assertGreaterThan(1000, strlen($legacy));

        foreach ([$group, $legacy] as $token) {
            $detail = $this->detail('HEMAT', query: self::SEPTEMBER.'&group='.$token);
            $this->assertSame($transaction->id, $detail['data'][0]['transactions'][0]['transaction_id']);
        }
    }

    public function test_detail_of_a_main_code_and_an_unregistered_code(): void
    {
        $this->seedCodeData();

        // As the main code of a two-code transaction APP26 gets one usage and Rp0 there.
        $app = $this->detail('APP26');
        $this->assertEquals([['2026-09-10', 1, 0], ['2026-09-05', 1, 100000]], array_map(fn (array $day) => [$day['date'], $day['usages'], $day['revenue']], $app['data']));
        $this->assertSame([1], $app['data'][0]['transactions'][0]['code_positions']);

        // Searched as typed; the code is normalized. One transaction with the code twice.
        $unregistered = $this->detail(' unreg26 ');
        $this->assertSame(['UNREG26', false], [$unregistered['code']['code'], $unregistered['code']['is_registered']]);
        $this->assertEquals(['transactions' => 1, 'usages' => 2, 'revenue' => 400000], $unregistered['totals']);
        $row = $unregistered['data'][0]['transactions'][0];
        $this->assertEquals([[1, 2], ['UNREG26', ' unreg26 '], 2, 400000, null], [$row['code_positions'], $row['raw_codes'], $row['usages'], $row['revenue'], $row['funnel']]);
    }

    public function test_detail_totals_match_the_rekap_and_days_keep_their_totals_across_pages(): void
    {
        $this->seedCodeData();
        $this->transaction(['RESELLER01'], 150000, '2026-09-10', '15:00:00');

        $rekap = collect($this->summary()['data'])->firstWhere('code', 'RESELLER01');
        $detail = $this->detail('RESELLER01', query: self::SEPTEMBER.'&per_page=2');

        $this->assertEquals([$rekap['usages'], $rekap['revenue']], [$detail['totals']['usages'], $detail['totals']['revenue']]);
        // The page shows two of the three transactions of that date, but the date keeps the whole day's totals.
        $this->assertEquals([3, 3, 650000, 2], [
            $detail['data'][0]['transactions_count'], $detail['data'][0]['usages'], $detail['data'][0]['revenue'], count($detail['data'][0]['transactions']),
        ]);
        $this->assertSame([3, 2, 2], [$detail['meta']['total'], $detail['meta']['per_page'], $detail['meta']['last_page']]);
    }

    public function test_detail_uses_the_shared_filters_and_validates_the_code(): void
    {
        $this->seedCodeData();

        $october = $this->detail('RESELLER01', query: '?year=2026&month=10');
        $this->assertSame([true, [], 0], [$october['is_empty'], $october['data'], $october['totals']['usages']]);

        // Like the rekap, a search only keeps the matching codes, so another code's detail is empty.
        $this->assertSame(0, $this->detail('RESELLER01', query: self::SEPTEMBER.'&search=app26')['totals']['usages']);

        Transaction::factory()->for($this->jadiasn)->withoutPaymentMethod()->create(['paid_date' => '2026-09-25', 'promo_code' => ['APP26']]);
        $this->assertSame(1, $this->detail('APP26', query: self::SEPTEMBER.'&payment_methods[]=Tidak%20diketahui')['totals']['transactions']);

        $this->actingAs($this->manager)->getJson(self::DETAIL_URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['platform_id' => 'Platform wajib diisi.', 'code' => 'Kode promo wajib diisi.']);
        $this->getJson(self::DETAIL_URL.'?platform_id=999&code=APP26')
            ->assertUnprocessable()->assertJsonValidationErrors(['platform_id' => 'Platform tidak ditemukan.']);
    }

    public function test_summary_and_usage_detail_use_net_nominal_and_fall_back_to_nominal_when_null(): void
    {
        $this->register('APP26', 'Aplikasi', 'Instagram');

        Transaction::factory()->for($this->jadiasn)->create([
            'paid_date' => '2026-09-10',
            'paid_time' => '10:00:00',
            'promo_code' => ['APP26'],
            'nominal' => 184000,
            'admin_fee' => 4000,
            'net_nominal' => 180000,
        ]);

        Transaction::factory()->for($this->jadiasn)->create([
            'paid_date' => '2026-09-10',
            'paid_time' => '09:00:00',
            'promo_code' => ['APP26'],
            'nominal' => 150000,
            'admin_fee' => null,
            'net_nominal' => null,
        ]);

        $summary = $this->summary();
        $row = collect($summary['data'])->firstWhere('code', 'APP26');
        $this->assertSame(2, $row['usages']);
        $this->assertEquals(330000, $row['revenue']);
        $this->assertEquals(330000, $summary['totals']['revenue']);

        $detail = $this->detail('APP26');
        $this->assertEquals(330000, $detail['totals']['revenue']);
        $rows = $detail['data'][0]['transactions'];

        $this->assertEquals(180000, $rows[0]['revenue']);
        $this->assertEquals(180000, $rows[0]['transaction_nominal']);
        $this->assertArrayNotHasKey('transaction_net_nominal', $rows[0]);

        $this->assertEquals(150000, $rows[1]['revenue']);
        $this->assertEquals(150000, $rows[1]['transaction_nominal']);
        $this->assertArrayNotHasKey('transaction_net_nominal', $rows[1]);
    }
}
