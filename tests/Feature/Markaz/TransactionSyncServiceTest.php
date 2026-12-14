<?php

namespace Tests\Feature\Markaz;

use App\Exceptions\InvalidMarkazTransactionException;
use App\Exceptions\MarkazApiException;
use App\Models\Funnel;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Models\TransactionPromoCode;
use App\Services\Markaz\TransactionSyncService;
use App\Services\PromoCodeService;
use App\Services\PromoCodeUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransactionSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private Platform $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(14, 0));
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.request_attempts' => 1, 'markaz.cache_store' => 'array']);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'test-key', 'expires_at' => now()->addDay()]);
        $this->platform = Platform::factory()->create(['slug' => 'jadiasn']);
    }

    public function test_multiple_pages_and_repeated_sync_do_not_duplicate_source_rows(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1)], 2, 2))->push($this->page([$this->row(2)], 2, 2))
            ->push($this->page([$this->row(1)], 2, 2))->push($this->page([$this->row(2)], 2, 2));
        $first = $this->sync(1);
        $second = $this->sync(1);
        $this->assertSame('success', $first->status);
        $this->assertSame(2, $first->records_created);
        $this->assertSame(0, $second->records_created);
        $this->assertSame(0, $second->records_updated);
        $this->assertDatabaseCount('transactions', 2);
        $this->assertSame('2026-11-24 14:00:00', Transaction::first()->synced_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('dashboard_snapshots', 0);
    }

    public function test_platform_and_source_id_is_the_identity_even_if_trx_id_changes(): void
    {
        $other = Platform::factory()->create();
        Transaction::factory()->for($other)->create(['markaz_transaction_id' => 1]);
        Http::fakeSequence()->push($this->page([$this->row(1)]))
            ->push($this->page([$this->row(1, ['trx_id' => 'new-order-number'])]));
        $this->sync();
        $this->sync();
        $this->assertDatabaseCount('transactions', 2);
        $this->assertSame('new-order-number', Transaction::where('platform_id', $this->platform->id)->sole()->trx_id);
    }

    public function test_payment_date_changes_and_later_failure_use_latest_source_status(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1, ['status' => 0, 'paid_date' => '-'])]))
            ->push($this->page([$this->row(1)]))
            ->push($this->page([$this->row(1, ['paid_date' => '2026-11-25 09:00:00'])]))
            ->push($this->page([$this->row(1, ['status' => 3, 'paid_date' => '-'])]));
        $this->sync();
        $this->assertNull(Transaction::sole()->paid_date);
        $this->sync();
        $this->assertSame('2026-11-24', Transaction::sole()->paid_date->toDateString());
        $this->sync();
        $this->assertSame('2026-11-25', Transaction::sole()->paid_date->toDateString());
        $this->assertSame('09:00:00', Transaction::sole()->paid_time);
        $this->sync();
        $row = Transaction::sole();
        $this->assertNull($row->markaz_paid_at);
        $this->assertSame('2026-11-25', $row->paid_date->toDateString());
        $this->assertSame(0, Transaction::successful()->count());
        $this->assertFalse($row->isSuccessful());
    }

    public function test_success_with_missing_payment_date_preserves_last_valid_value(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1, ['paid_date' => null])]))
            ->push($this->page([$this->row(1)]))
            ->push($this->page([$this->row(1, ['paid_date' => ''])]));
        $this->sync();
        $this->assertTrue(Transaction::sole()->isSuccessful());
        $this->assertNull(Transaction::sole()->paidAt());
        $this->sync();
        $lastPaid = Transaction::sole()->paidAt();
        $this->sync();
        $this->assertTrue($lastPaid->equalTo(Transaction::sole()->paidAt()));
        $this->assertNull(Transaction::sole()->markaz_paid_at);
    }

    #[DataProvider('statuses')]
    public function test_effective_status_fallback_and_zero_are_persisted(?int $source, ?int $effective, ?int $expected): void
    {
        Http::fake(['*' => Http::response($this->page([$this->row(1, ['status' => $source, 'effective_status' => $effective])]))]);
        $this->sync();
        $this->assertSame($source, Transaction::sole()->source_status);
        $this->assertSame($effective, Transaction::sole()->effective_status);
        $this->assertSame($expected, Transaction::sole()->reportStatus()?->value);
    }

    public static function statuses(): array
    {
        return [[1, 0, 0], [0, 2, 2], [1, null, 1], [null, null, null], [4, null, 4], [3, null, 3]];
    }

    public function test_claim_and_group_member_rows_are_stored_without_inventing_payment_values(): void
    {
        Http::fake(['*' => Http::response($this->page([
            $this->row(1, ['ref_id' => 1, 'is_claim_coupon' => true, 'nominal' => 0, 'net_nominal' => 0]),
            $this->row(2, ['ref_id' => 1, 'customer_id' => 99, 'nominal' => 0, 'net_nominal' => 0]),
        ], 2))]);
        $this->sync();
        $this->assertTrue(Transaction::where('markaz_transaction_id', 1)->sole()->is_claim_coupon);
        $member = Transaction::where('markaz_transaction_id', 2)->sole();
        $this->assertSame(1, $member->markaz_ref_id);
        $this->assertSame(99, $member->markaz_customer_id);
        $this->assertSame('0.00', $member->net_nominal);
        $this->assertSame('0.00', $member->nominal);
    }

    public function test_partial_keeps_page_one_and_rerun_starts_at_page_one(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1)], 2, 2))->push([], 429, ['Retry-After' => '60'])
            ->push($this->page([$this->row(1)], 2, 2))->push($this->page([$this->row(2)], 2, 2));
        try {
            $this->sync(1);
            $this->fail('Expected page failure.');
        } catch (MarkazApiException $exception) {
            $this->assertSame(60, $exception->retryAfterSeconds);
        }
        $this->assertSame('partial', SyncLog::sole()->status);
        $this->assertSame(1, SyncLog::sole()->records_created);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('dashboard_snapshots', 0);
        $this->travel(61)->seconds();
        $this->assertSame('success', $this->sync(1)->status);
        $requests = Http::recorded();
        $this->assertSame(1, $requests[2][0]['page']);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_invalid_second_record_rolls_back_the_entire_page_without_leaking_personal_data(): void
    {
        Http::fake(['*' => Http::response($this->page([
            $this->row(1), $this->row(2, ['id' => null, 'customer_name' => 'PRIVATE CUSTOMER']),
        ], 2))]);
        try {
            $this->sync();
            $this->fail('Expected validation failure.');
        } catch (InvalidMarkazTransactionException $exception) {
            $this->assertStringNotContainsString('PRIVATE', $exception->getMessage());
        }
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('failed', SyncLog::sole()->status);
        $this->assertSame(2, SyncLog::sole()->records_fetched);
        $this->assertStringNotContainsString('PRIVATE', SyncLog::sole()->error_message);
    }

    public function test_promo_processing_failure_rolls_back_source_and_usage_rows(): void
    {
        app(PromoCodeService::class)->create($this->platform->id, 'HEMAT');
        $promo = \Mockery::mock(PromoCodeUsageService::class, [app(PromoCodeService::class)])->makePartial();
        $this->instance(PromoCodeUsageService::class, $promo);
        $promo->shouldReceive('normalize')->once()->ordered()->passthru();
        $promo->shouldReceive('normalize')->once()->ordered()->andThrow(new \RuntimeException('unexpected failure'));
        Http::fake(['*' => Http::response($this->page([
            $this->row(1, ['promo_codes' => ['HEMAT']]), $this->row(2),
        ], 2))]);
        try {
            $this->sync();
            $this->fail('Expected processing failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('unexpected failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_promo_codes', 0);
        $this->assertSame('failed', SyncLog::sole()->status);
        $this->assertSame(0, SyncLog::sole()->records_created);
    }

    public function test_stored_promo_list_survives_observer_reprocessing_until_explicitly_cleared(): void
    {
        $master = app(PromoCodeService::class)->create($this->platform->id, 'HEMAT');
        $raw = null;
        Http::fakeSequence()->push($this->page([$this->row(1, ['promo_code' => $raw, 'promo_codes' => [' hemat ']])]))
            ->push($this->page([$this->row(1, ['promo_code' => $raw, 'promo_codes' => ['HEMAT'], 'paid_date' => '2026-11-25 10:00:00'])]))
            ->push($this->page([$this->row(1, ['promo_code' => '["HEMAT"]', 'promo_codes' => []])]));
        $this->sync();
        $usage = Transaction::sole()->promoCodeUsages()->sole();
        $this->assertSame('HEMAT', $usage->code_snapshot);
        $this->assertNull($usage->funnel_id_snapshot);
        $funnel = Funnel::factory()->create();
        $master->update(['funnel_id' => $funnel->id]);
        $this->sync();
        $this->assertSame(['HEMAT'], Transaction::sole()->promo_code);
        $this->assertSame($usage->id, Transaction::sole()->promoCodeUsages()->sole()->id);
        $this->assertNull(Transaction::sole()->promoCodeUsages()->sole()->funnel_id_snapshot);
        // Payment corrections reprocess the same stored promo list.
        Transaction::sole()->update(['paid_time' => '11:00:00']);
        $this->assertSame('HEMAT', Transaction::sole()->promoCodeUsages()->sole()->code_snapshot);

        $this->sync();
        $this->assertSame([], Transaction::sole()->promo_code);
        $this->assertDatabaseCount('transaction_promo_codes', 0);
    }

    public function test_json_promo_objects_preserve_existing_usage_until_a_real_empty_list_arrives(): void
    {
        Http::fakeSequence()
            ->push($this->page([$this->row(1, ['promo_codes' => ['HEMAT']])]))
            ->push($this->page([
                $this->row(1, ['promo_codes' => (object) []]),
                $this->row(2, ['promo_codes' => (object) ['0' => 'HEMAT']]),
            ], 2))
            ->push($this->page([$this->row(1, ['promo_codes' => []])]));

        $this->sync();
        $transaction = Transaction::sole();
        $usageId = $transaction->promoCodeUsages()->sole()->id;

        $this->sync();
        $this->assertTrue($transaction->refresh()->promo_code_anomaly);
        $this->assertSame($usageId, $transaction->promoCodeUsages()->sole()->id);
        $this->assertTrue(Transaction::where('markaz_transaction_id', 2)->sole()->promo_code_anomaly);
        $this->assertDatabaseCount('transaction_promo_codes', 1);

        $this->sync();
        $this->assertFalse($transaction->refresh()->promo_code_anomaly);
        $this->assertSame([], $transaction->promo_code);
        $this->assertDatabaseCount('transaction_promo_codes', 0);
    }

    public function test_fallback_preserves_plain_codes_that_look_like_json_numbers(): void
    {
        $rows = [];
        foreach (['1E2', '001', '["1E2"]', '"001"', '[]', 'null', '[broken'] as $index => $raw) {
            $row = $this->row($index + 1, ['promo_code' => $raw]);
            unset($row['promo_codes']);
            $rows[] = $row;
        }
        Http::fake(['*' => Http::response($this->page($rows))]);

        $this->sync();

        $transactions = Transaction::query()->orderBy('markaz_transaction_id')->get();
        $this->assertSame([['1E2'], ['001'], ['1E2'], ['001'], [], []], $transactions->take(6)->pluck('promo_code')->all());
        $this->assertSame([false, false, false, false, false, false, true], $transactions->pluck('promo_code_anomaly')->all());
        $this->assertSame(['1E2', '001', '1E2', '001'], TransactionPromoCode::query()->orderBy('transaction_id')->pluck('code_snapshot')->all());
    }

    public function test_fallback_raw_json_preserves_blank_first_position_and_anomalies(): void
    {
        $row = $this->row(1, ['promo_code' => '["", "res"]']);
        unset($row['promo_codes']);
        Http::fakeSequence()->push($this->page([$row]))
            ->push($this->page([$this->row(1, ['promo_codes' => ['A', 'B', 'C']])]));
        $this->sync();
        $usage = Transaction::sole()->promoCodeUsages()->sole();
        $this->assertSame(2, $usage->code_position);
        $this->assertSame('RES', $usage->code_snapshot);
        $this->sync();
        $this->assertTrue(Transaction::sole()->promo_code_anomaly);
        $this->assertSame($usage->id, Transaction::sole()->promoCodeUsages()->sole()->id);
    }

    public function test_pending_to_success_creates_promo_and_failed_preserves_history_but_is_not_successful(): void
    {
        app(PromoCodeService::class)->create($this->platform->id, 'HEMAT');
        Http::fakeSequence()->push($this->page([$this->row(1, ['status' => 0, 'promo_codes' => ['HEMAT']])]))
            ->push($this->page([$this->row(1, ['promo_codes' => ['HEMAT']])]))
            ->push($this->page([$this->row(1, ['status' => 3, 'promo_codes' => ['HEMAT']])]));
        $this->sync();
        $this->assertSame(0, Transaction::sole()->promoCodeUsages()->count());
        $this->sync();
        $usage = Transaction::sole()->promoCodeUsages()->sole();
        $this->sync();
        $this->assertSame($usage->id, Transaction::sole()->promoCodeUsages()->sole()->id);
        $this->assertSame(0, Transaction::promoAnalyzable()->count());
    }

    public function test_pagination_changes_or_duplicate_ids_stop_the_unit(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1)], 2, 2))
            ->push($this->page([$this->row(1)], 2, 2));
        $this->expectExceptionMessage('duplicate_source_id');
        try {
            $this->sync(1);
        } finally {
            $this->assertSame('partial', SyncLog::sole()->status);
            $this->assertDatabaseCount('transactions', 1);
        }
    }

    public function test_changed_total_between_pages_leaves_unit_partial(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1)], 2, 2))
            ->push($this->page([$this->row(2)], 3, 3));
        $this->expectExceptionMessage('pagination_changed');
        try {
            $this->sync(1);
        } finally {
            $this->assertSame('partial', SyncLog::sole()->status);
            $this->assertDatabaseCount('transactions', 1);
        }
    }

    public function test_valid_empty_response_is_success_without_deleting_local_history(): void
    {
        Transaction::factory()->for($this->platform)->create();
        Http::fake(['*' => Http::response($this->page([]))]);
        $log = $this->sync();
        $this->assertSame('success', $log->status);
        $this->assertSame(0, $log->records_fetched);
        $this->assertDatabaseCount('transactions', 1);
    }

    #[DataProvider('invalidRows')]
    public function test_invalid_source_fields_do_not_silently_default_or_truncate(array $changes): void
    {
        Http::fake(['*' => Http::response($this->page([$this->row(1, $changes)]))]);
        $this->expectException(InvalidMarkazTransactionException::class);
        try {
            $this->sync();
        } finally {
            $this->assertDatabaseCount('transactions', 0);
            $this->assertSame('failed', SyncLog::sole()->status);
        }
    }

    public static function invalidRows(): array
    {
        return [
            [['status' => 5]], [['effective_status' => 'unknown']], [['is_claim_coupon' => null]],
            [['paid_date' => '2026-02-30 10:00:00']], [['created_at' => '2026-11-22 12:00:00']],
            [['net_nominal' => null]], [['nominal' => '100.123']], [['customer_id' => -1]],
        ];
    }

    public function test_malformed_promo_does_not_prevent_other_transactions_from_syncing(): void
    {
        Http::fakeSequence()->push($this->page([
            $this->row(1, ['promo_codes' => ['code' => 'HEMAT'], 'status' => 0]),
            $this->row(2, ['promo_codes' => ['HEMAT'], 'promo_code' => ['ignored']]),
            $this->row(3, ['promo_codes' => [str_repeat('A', 256)]]),
        ], 3))->push($this->page([$this->row(1, ['promo_codes' => ['HEMAT']])]));

        $this->sync();
        $rows = Transaction::query()->orderBy('markaz_transaction_id')->get();
        $this->assertSame([true, false, true], $rows->pluck('promo_code_anomaly')->all());
        $this->assertSame(['HEMAT'], $rows[1]->promo_code);
        $this->assertDatabaseCount('transaction_promo_codes', 1);
        $this->assertSame('success', SyncLog::sole()->status);

        $this->sync();
        $this->assertFalse($rows[0]->refresh()->promo_code_anomaly);
        $this->assertSame('HEMAT', $rows[0]->promoCodeUsages()->sole()->code_snapshot);
    }

    public function test_invalid_unit_parameters_do_not_leave_running_logs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        try {
            app(TransactionSyncService::class)->sync($this->platform, '2026-02-30', '2026-03-01');
        } finally {
            $this->assertDatabaseCount('sync_logs', 0);
            Http::assertNothingSent();
        }
    }

    public function test_source_update_can_revoke_claim_flag_instead_of_keeping_default_or_previous_value(): void
    {
        Http::fakeSequence()->push($this->page([$this->row(1, ['is_claim_coupon' => true])]))
            ->push($this->page([$this->row(1, ['is_claim_coupon' => false])]));
        $this->sync();
        $this->assertTrue(Transaction::sole()->is_claim_coupon);
        $this->sync();
        $this->assertFalse(Transaction::sole()->is_claim_coupon);
    }

    public function test_wib_timestamps_and_money_are_mapped_without_using_local_created_at(): void
    {
        Http::fake(['*' => Http::response($this->page([$this->row(1, [
            'created_at' => '2026-11-23T16:50:00+00:00', 'paid_date' => '2026-11-23T17:10:00+00:00',
        ])]))]);
        $this->sync();
        $row = Transaction::sole();
        $this->assertSame('2026-11-23 23:50:00', $row->markaz_created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-24', $row->paid_date->toDateString());
        $this->assertSame('00:10:00', $row->paid_time);
        $this->assertSame('182000.00', $row->nominal);
        $this->assertSame('180000.00', $row->net_nominal);
        $this->assertSame('20000.00', $row->voucher_discount);
        $this->assertNotEquals($row->markaz_created_at, $row->created_at);
    }

    private function sync(int $perPage = 1000): SyncLog
    {
        return app(TransactionSyncService::class)->sync($this->platform, '2026-11-23', '2026-11-24', perPage: $perPage);
    }

    private function row(int $id, array $changes = []): array
    {
        return array_replace([
            'id' => $id, 'trx_id' => 'order-'.$id, 'customer_id' => 7, 'ref_id' => $id,
            'created_at' => '2026-11-23 23:50:00', 'paid_date' => '2026-11-24 00:10:00',
            'status' => 1, 'effective_status' => null, 'is_claim_coupon' => false,
            'nominal' => '182000.00', 'net_nominal' => '180000.00', 'product_price' => '200000.00',
            'voucher_discount' => '20000.00', 'admin_fee' => '2000.00', 'payment_method' => 'BNI',
            'product' => 'Paket', 'product_type' => 'Perdana', 'customer_name' => 'Test customer',
            'customer_email' => 'test@example.test', 'customer_phone' => '08123456789',
            'promo_code' => null, 'promo_codes' => [],
        ], $changes);
    }

    private function page(array $rows, ?int $total = null, int $lastPage = 1): array
    {
        return ['status' => true, 'data' => $rows, 'meta' => ['total' => $total ?? count($rows), 'last_page' => $lastPage]];
    }
}
