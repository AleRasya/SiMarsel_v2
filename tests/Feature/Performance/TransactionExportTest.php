<?php

namespace Tests\Feature\Performance;

use App\Enums\MarkazTransactionStatus;
use App\Models\Account;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Transaction;
use App\Services\TransactionListExportService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\TestCase;

/**
 * FIX-14-BE-02: Export Daftar Transaksi in Excel, with the list filter, 14 columns, and every row.
 */
class TransactionExportTest extends TestCase
{
    use RefreshDatabase;

    private const LIST_URL = '/api/performance/transactions';

    private const EXPORT_URL = '/api/performance/transactions/export';

    private const RANGE = 'date_from=2026-11-01&date_to=2026-11-30';

    private Account $manager;

    private Platform $platformA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->first();
        $this->platformA = Platform::factory()->create(['slug' => 'app-a', 'name' => 'App A']);
    }

    public function test_the_file_has_the_14_headers_in_order_and_every_row_of_the_list_filter_in_the_list_order(): void
    {
        foreach (range(1, 100) as $i) {
            $this->trx('T-'.$i, ['markaz_created_at' => '2026-11-'.str_pad((string) (($i % 4) + 1), 2, '0', STR_PAD_LEFT).' 10:00:00']);
        }

        $query = self::RANGE.'&statuses[]=success&search=T-';
        $rows = $this->sheetRows($this->download($query));

        $this->assertSame(TransactionListExportService::HEADERS, $rows[0]);
        $this->assertCount(14, $rows[0]);
        $this->assertCount(101, $rows, 'One header row and one row per checkout.');

        $listed = $this->listedTrxIds($query.'&per_page=100');
        $this->assertCount(100, $listed);
        $this->assertSame($listed, array_column(array_slice($rows, 1), 0), 'The file and the list read the same rows in the same order.');
    }

    public function test_the_money_and_status_cells_match_the_detail_and_pending_has_no_revenue_contribution(): void
    {
        $money = ['product_price' => 200000, 'voucher_discount' => 20000, 'admin_fee' => 3000, 'nominal' => 183000, 'net_nominal' => 180000];
        $this->trx('SUCCESS', ['trx_id' => 'SUCCESS', ...$money]);
        $this->trx('PENDING', ['trx_id' => 'PENDING', ...$money, ...$this->statuses(MarkazTransactionStatus::Pending), 'paid_date' => null, 'paid_time' => null]);

        $rows = collect($this->sheetRows($this->download(self::RANGE)))->keyBy(0);
        $header = TransactionListExportService::HEADERS;
        $success = array_combine($header, $rows['SUCCESS']);
        $pending = array_combine($header, $rows['PENDING']);

        $this->assertSame('200000', $success['Harga Paket']);
        $this->assertSame('20000', $success['Potongan Voucher']);
        $this->assertSame('3000', $success['Biaya Admin']);
        $this->assertSame('183000', $success['Nominal Tagihan']);
        $this->assertSame('180000', $success['Nominal Bersih']);
        $this->assertSame('180000', $success['Kontribusi Omzet']);
        $this->assertSame('Success', $success['Status']);

        $this->assertSame('183000', $pending['Nominal Tagihan']);
        $this->assertSame('180000', $pending['Nominal Bersih']);
        $this->assertSame('', $pending['Kontribusi Omzet'], 'Pending keeps its billed nominal and an empty revenue cell.');
        $this->assertSame('Pending', $pending['Status']);
        $this->assertSame('Belum tersedia', $pending['Tanggal Dibayar']);
    }

    public function test_export_falls_back_to_nominal_when_net_nominal_is_null(): void
    {
        $this->trx('FILLED', ['nominal' => 183000, 'admin_fee' => 3000, 'net_nominal' => 180000]);
        $this->trx('LEGACY', ['nominal' => 150000, 'admin_fee' => null, 'net_nominal' => null]);

        $rows = collect($this->sheetRows($this->download(self::RANGE)))->keyBy(0);
        $header = TransactionListExportService::HEADERS;
        $filled = array_combine($header, $rows['FILLED']);
        $legacy = array_combine($header, $rows['LEGACY']);

        $this->assertSame('183000', $filled['Nominal Tagihan']);
        $this->assertSame('180000', $filled['Nominal Bersih']);
        $this->assertSame('180000', $filled['Kontribusi Omzet']);

        $this->assertSame('150000', $legacy['Nominal Tagihan']);
        $this->assertSame('150000', $legacy['Nominal Bersih']);
        $this->assertSame('150000', $legacy['Kontribusi Omzet']);
    }

    public function test_group_members_and_claims_follow_the_list_rules_and_text_is_not_a_formula(): void
    {
        $this->trx('GRP-1', ['markaz_transaction_id' => 5001, 'nominal' => 300000, 'net_nominal' => 300000]);
        $this->trx('GRP-1-M1', ['markaz_transaction_id' => 5002, 'markaz_ref_id' => 5001]);
        $this->trx('CLAIM-1', ['markaz_transaction_id' => 5004, 'is_claim_coupon' => true, 'nominal' => 0, 'net_nominal' => 0]);
        $this->trx('FORMULA', ['product' => '=HYPERLINK("http://example.test","x")', 'customer_name' => '+62 Rina']);

        $rows = $this->sheetRows($this->download(self::RANGE));
        $trxIds = array_column(array_slice($rows, 1), 0);

        $this->assertEqualsCanonicalizing(['GRP-1', 'CLAIM-1', 'FORMULA'], $trxIds);
        $this->assertNotContains('GRP-1-M1', $trxIds);

        $formula = collect($rows)->firstWhere(0, 'FORMULA');
        $this->assertSame('=HYPERLINK("http://example.test","x")', $formula[4]);
        $this->assertSame('+62 Rina', $formula[5]);

        $claim = collect($rows)->firstWhere(0, 'CLAIM-1');
        $this->assertSame('0', $claim[11], 'A claim has a Nominal Bersih of 0.');
        $this->assertSame('', $claim[12], 'A claim adds no revenue.');
    }

    public function test_the_workbook_has_one_sheet_and_formula_like_text_stays_text(): void
    {
        $this->trx('XLSX-1', ['product' => '=SUM(1,1)']);
        $this->trx('XLSX-2');

        $sheets = $this->sheets($this->download(self::RANGE));

        $this->assertSame([TransactionListExportService::SHEET], array_keys($sheets));
        $rows = $sheets[TransactionListExportService::SHEET];
        $this->assertCount(3, $rows);
        $this->assertSame('=SUM(1,1)', collect($rows)->firstWhere(0, 'XLSX-1')[4]);
    }

    public function test_export_never_contains_customer_contact_and_freelance_cannot_search_by_contact_via_export(): void
    {
        $this->trx('EXP-CONTACT', [
            'customer_name' => 'Rina Export',
            'customer_email' => 'rina.export@example.test',
            'customer_phone' => '081277665544',
        ]);

        $freelance = Account::create([
            'username' => 'freelance-export',
            'role_id' => Role::where('code_role', Role::FREELANCE)->value('id'),
            'fullname' => 'Freelance Export',
            'password' => 'Rahasia123!',
        ]);

        // Export never includes email or phone for any role
        foreach ([$this->manager, $freelance] as $actor) {
            $content = $this->actingAs($actor)
                ->get(self::EXPORT_URL.'?'.self::RANGE)
                ->assertOk()
                ->streamedContent();
            $rows = $this->sheetRows($content);
            $flat = implode(' ', array_merge(...$rows));
            $this->assertStringNotContainsString('rina.export@example.test', $flat);
            $this->assertStringNotContainsString('081277665544', $flat);
            $this->assertCount(2, $rows);
        }

        // Freelance searching by email or phone via export gets 0 data rows
        foreach (['rina.export@example.test', '081277665544'] as $contactTerm) {
            $content = $this->actingAs($freelance)
                ->get(self::EXPORT_URL.'?'.self::RANGE.'&search='.urlencode($contactTerm))
                ->assertOk()
                ->streamedContent();
            $this->assertCount(1, $this->sheetRows($content), 'Only header row should exist.');
        }

        // Freelance searching by trx_id or name via export still gets the row
        $byName = $this->actingAs($freelance)
            ->get(self::EXPORT_URL.'?'.self::RANGE.'&search=Rina+Export')
            ->assertOk()
            ->streamedContent();
        $this->assertCount(2, $this->sheetRows($byName));

        // Admin/Manager searching by email via export still gets the row
        $adminByEmail = $this->actingAs($this->manager)
            ->get(self::EXPORT_URL.'?'.self::RANGE.'&search='.urlencode('rina.export@example.test'))
            ->assertOk()
            ->streamedContent();
        $this->assertCount(2, $this->sheetRows($adminByEmail));
    }

    public function test_be03_the_detail_and_the_file_show_the_same_financial_details_and_report_statuses(): void
    {
        $money = ['product_price' => 200000, 'voucher_discount' => 20000, 'admin_fee' => 3000, 'nominal' => 183000, 'net_nominal' => 180000];
        $rows = [
            'SUCCESS' => $this->trx('SUCCESS', $money),
            'PENDING-ZERO' => $this->trx('PENDING-ZERO', [...$money, ...$this->statuses(MarkazTransactionStatus::Success, MarkazTransactionStatus::Pending), 'paid_date' => null]),
            'EXPIRED' => $this->trx('EXPIRED', [...$money, ...$this->statuses(MarkazTransactionStatus::Pending, MarkazTransactionStatus::Expired), 'paid_date' => null]),
            'FAILED' => $this->trx('FAILED', [...$money, ...$this->statuses(MarkazTransactionStatus::Failed)]),
            'CANCELED' => $this->trx('CANCELED', [...$money, ...$this->statuses(MarkazTransactionStatus::Canceled), 'paid_date' => null]),
            'UNKNOWN' => $this->trx('UNKNOWN', [...$money, 'source_status' => null, 'effective_status' => null, 'paid_date' => null]),
        ];

        $file = collect($this->sheetRows($this->download(self::RANGE)))->keyBy(0);
        $header = TransactionListExportService::HEADERS;
        $expected = ['SUCCESS' => 'Success', 'PENDING-ZERO' => 'Pending', 'EXPIRED' => 'Expired', 'FAILED' => 'Failed', 'CANCELED' => 'Canceled', 'UNKNOWN' => 'Status belum tersedia'];

        foreach ($rows as $trxId => $transaction) {
            $detail = $this->actingAs($this->manager)->getJson(self::LIST_URL.'/'.$transaction->id)->assertOk()->json('data');
            $cells = array_combine($header, $file[$trxId]);

            $this->assertSame($expected[$trxId], $detail['status']['label'], $trxId);
            $this->assertSame($detail['status']['label'], $cells['Status'], $trxId);

            foreach (['product_price' => 'Harga Paket', 'voucher_discount' => 'Potongan Voucher', 'admin_fee' => 'Biaya Admin', 'nominal' => 'Nominal Tagihan', 'net_nominal' => 'Nominal Bersih'] as $field => $column) {
                $this->assertEquals($detail['financials'][$field], $cells[$column], "{$trxId} {$column}");
            }

            $contribution = $detail['financials']['revenue_contribution'];
            $this->assertSame($contribution === null ? '' : (string) (int) $contribution, $cells['Kontribusi Omzet'], $trxId);
        }

        $this->assertSame('180000', array_combine($header, $file['SUCCESS'])['Kontribusi Omzet']);
        $this->assertSame('', array_combine($header, $file['FAILED'])['Kontribusi Omzet'], 'A Failed payment leaves Omzet.');
    }

    public function test_only_excel_is_offered_and_a_guest_gets_no_file(): void
    {
        foreach (['csv', 'pdf'] as $format) {
            $this->actingAs($this->manager)->getJson(self::EXPORT_URL.'?'.self::RANGE.'&format='.$format)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('format');
        }

        $this->app['auth']->forgetGuards();
        $this->getJson(self::EXPORT_URL.'?'.self::RANGE)->assertUnauthorized();
    }

    /**
     * @return array<int, string>
     */
    private function listedTrxIds(string $query): array
    {
        return array_column($this->actingAs($this->manager)->getJson(self::LIST_URL.'?'.$query)->json('data'), 'trx_id');
    }

    private function download(string $query): string
    {
        $response = $this->actingAs($this->manager)
            ->get(self::EXPORT_URL.'?'.$query)
            ->assertOk()
            ->assertHeader('content-disposition');

        return $response->streamedContent();
    }

    /**
     * @return array<string, list<list<string>>>
     */
    private function sheets(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        file_put_contents($path, $content);

        $reader = new XlsxReader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = array_map(fn (mixed $cell) => (string) $cell, $row->toArray());
            }
        }

        $reader->close();
        unlink($path);

        return $sheets;
    }

    /**
     * The rows of the one sheet, every cell as text and padded to the header width.
     *
     * @return list<list<string>>
     */
    private function sheetRows(string $content): array
    {
        return array_map(
            fn (array $row) => array_pad($row, count(TransactionListExportService::HEADERS), ''),
            $this->sheets($content)[TransactionListExportService::SHEET],
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function trx(string $trxId, array $overrides = []): Transaction
    {
        return Transaction::factory()->forPlatform($this->platformA)->create([
            'trx_id' => $trxId,
            'markaz_created_at' => '2026-11-12 10:00:00',
            'paid_date' => '2026-11-12',
            'paid_time' => '10:05:00',
            'net_nominal' => 100000,
            ...$overrides,
        ]);
    }

    /**
     * @return array{source_status: int, effective_status: int|null}
     */
    private function statuses(MarkazTransactionStatus $source, ?MarkazTransactionStatus $effective = null): array
    {
        return ['source_status' => $source->value, 'effective_status' => $effective?->value];
    }
}
