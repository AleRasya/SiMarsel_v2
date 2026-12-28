<?php

namespace Tests\Feature\Markaz;

use App\Exceptions\MarkazManualDispatchException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\MarkazSyncRequest;
use App\Models\MarkazSyncRequestUnit;
use App\Models\Platform;
use App\Models\Role;
use App\Models\SyncLog;
use App\Services\Markaz\MarkazManualRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class MarkazManualRequestsTest extends TestCase
{
    use RefreshDatabase;

    private Platform $platform;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 14:00:00', 'Asia/Jakarta'));
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database', 'markaz.request_attempts' => 1]);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'synthetic-key', 'expires_at' => now()->addMonth()]);
        $this->platform = Platform::factory()->create();
        $this->account = $this->user('MGR', 'manager-one');
        $this->actingAs($this->account);
    }

    private function user(string $code, string $username): Account
    {
        return Account::create(['role_id' => Role::firstOrCreate(['code_role' => $code], ['name' => $code])->id,
            'username' => $username, 'fullname' => $username, 'password' => 'synthetic1234']);
    }

    private function submit(array $changes = [])
    {
        return $this->postJson('/api/markaz/resync', array_replace(['platform_id' => $this->platform->id,
            'dataset' => 'both', 'date_from' => '2026-11-24', 'date_to' => '2026-11-25'], $changes));
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync,markaz-manual', '--once' => true, '--timeout' => 900])->assertSuccessful();
    }

    public function test_seven_days_inclusive_has_eight_units_and_eight_days_is_rejected_without_writes(): void
    {
        $this->submit(['date_from' => '2026-11-18'])->assertUnprocessable()->assertJsonValidationErrors('date_to');
        $this->assertDatabaseCount('markaz_sync_requests', 0);
        $this->submit(['date_from' => '2026-11-19'])->assertAccepted()->assertJsonPath('queued', 8);
        $this->assertDatabaseCount('markaz_sync_requests', 1);
        $this->assertDatabaseCount('markaz_sync_request_units', 8);
        $this->assertDatabaseCount('jobs', 8);
        $this->assertDatabaseCount('sync_logs', 0);
        Http::assertNothingSent();
    }

    public function test_one_active_request_per_platform_is_shared_across_accounts_and_other_platform_is_allowed(): void
    {
        $this->submit()->assertAccepted();
        $this->actingAs($this->user('EMP', 'employee-two'));
        $this->submit(['dataset' => 'downloader'])->assertUnprocessable()->assertJsonValidationErrors('platform_id');
        $other = Platform::factory()->create();
        $this->submit(['platform_id' => $other->id])->assertAccepted();
        $this->assertDatabaseCount('markaz_sync_requests', 2);
        $this->getJson('/api/markaz/requests')->assertOk()->assertJsonCount(2, 'active_requests');
    }

    public function test_real_workers_update_progress_and_keep_request_and_logs_after_queue_jobs_are_deleted(): void
    {
        Http::fake(fn ($request) => str_contains($request->url(), '/api/transaction')
            ? Http::response(['status' => true, 'data' => [], 'meta' => ['total' => 0, 'last_page' => 1]])
            : Http::response(['status' => true, 'data' => ['date' => '2026-11-25', 'total' => 0, 'is_final' => false]]));
        $id = $this->submit(['date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        $this->getJson('/api/markaz/requests/'.$id)->assertOk()->assertJsonPath('data.status', 'queued')->assertJsonPath('data.total', 2);
        $this->work();
        $this->getJson('/api/markaz/requests/'.$id)->assertOk()->assertJsonPath('data.status', 'running')->assertJsonPath('data.succeeded', 1);
        $this->work();
        $this->assertDatabaseCount('jobs', 0);
        $this->getJson('/api/markaz/requests/'.$id)->assertOk()->assertJsonPath('data.status', 'success')->assertJsonPath('data.succeeded', 2)
            ->assertJsonCount(2, 'data.units')->assertJsonCount(1, 'data.units.0.logs')->assertJsonPath('data.units.0.logs.0.status', 'success');
        $this->assertSame(2, SyncLog::whereNotNull('request_unit_id')->count());
        $this->assertDatabaseCount('dashboard_snapshots', 0);
        $this->submit(['date_from' => '2026-11-25'])->assertAccepted();
        $this->assertDatabaseCount('markaz_sync_requests', 2);
    }

    public function test_retry_keeps_same_unit_and_active_request_until_final_outcome(): void
    {
        Http::fakeSequence()->push([], 503)->push(['status' => true, 'data' => ['date' => '2026-11-25', 'total' => 0, 'is_final' => false]]);
        $id = $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        $this->work();
        $this->getJson('/api/markaz/requests/'.$id)->assertJsonPath('data.status', 'running')->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.succeeded', 0)->assertJsonPath('data.units.0.status', 'queued');
        $this->submit()->assertUnprocessable()->assertJsonValidationErrors('platform_id');
        $this->travel(31)->seconds();
        $this->work();
        $this->getJson('/api/markaz/requests/'.$id)->assertJsonPath('data.status', 'success')->assertJsonPath('data.succeeded', 1)->assertJsonCount(2, 'data.units.0.logs');
        $this->assertDatabaseCount('markaz_sync_request_units', 1);
    }

    public function test_mixed_terminal_results_are_partial_and_release_platform_only_after_all_units_end(): void
    {
        Http::fake(fn ($request) => str_contains($request->url(), '/api/transaction')
            ? Http::response([], 401)
            : Http::response(['status' => true, 'data' => ['date' => '2026-11-25', 'total' => 2, 'is_final' => false]]));
        $id = $this->submit(['date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        $this->work();
        $this->submit()->assertUnprocessable();
        $this->work();
        $this->getJson('/api/markaz/requests/'.$id)->assertJsonPath('data.status', 'partial')->assertJsonPath('data.failed', 1)->assertJsonPath('data.succeeded', 1);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->submit()->assertAccepted();
    }

    public function test_manual_request_alerts_once_after_its_last_unit_with_the_final_failed_count(): void
    {
        config(['notifications.enabled' => true]);
        Http::fake(fn ($request) => str_contains($request->url(), '/api/transaction')
            ? Http::response([], 401)
            : Http::response(['status' => true, 'data' => ['date' => '2026-11-25', 'total' => 2, 'is_final' => false]]));
        $id = $this->submit(['date_from' => '2026-11-25'])->assertAccepted()->json('request_id');

        $this->work();
        $this->assertSame(0, $this->account->notifications()->count(), 'no alert while the request still has an open unit');
        $this->work();

        $notice = $this->account->notifications()->sole();
        $this->assertSame('markaz.fail:manual:'.$id, $notice->dedupe_key);
        $this->assertSame(1, $notice->data['failed_units_count']);
        $this->assertSame('transaction', $notice->data['units'][0]['dataset']);
        $this->assertSame('token_rejected', $notice->data['error_code']);
    }

    public function test_exhausted_failure_is_terminal_and_old_failed_job_cannot_reopen_completed_request(): void
    {
        Http::fake(['*' => Http::response([], 401)]);
        $id = $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        $this->work();
        $this->getJson('/api/markaz/requests/'.$id)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failed', 1);
        $failedId = DB::table('failed_jobs')->value('uuid');
        $this->artisan('queue:retry', ['id' => [$failedId]])->assertSuccessful();
        $this->work();
        Http::assertSentCount(1);
        $this->assertSame('failed', MarkazSyncRequest::find($id)->status);
    }

    public function test_dispatch_failure_preserves_outbox_and_retry_dispatches_each_unit_once(): void
    {
        $original = Bus::getFacadeRoot();
        Bus::shouldReceive('dispatch')->once()->andReturnUsing(function ($job) use ($original) {
            $original->dispatch($job);
            throw new RuntimeException('synthetic infrastructure failure');
        });
        try {
            app(MarkazManualRequestService::class)->create($this->platform->id, $this->account->id, 'transaction', '2026-11-24', '2026-11-25');
            $this->fail('Dispatch must not hide infrastructure failures.');
        } catch (RuntimeException $exception) {
            $this->assertInstanceOf(MarkazManualDispatchException::class, $exception);
            $this->assertSame('synthetic infrastructure failure', $exception->getPrevious()->getMessage());
        } finally {
            Bus::swap($original);
        }
        $this->assertDatabaseCount('markaz_sync_requests', 1);
        $this->assertSame(2, MarkazSyncRequestUnit::whereNull('dispatched_at')->count());
        $this->assertDatabaseCount('jobs', 0);
        app(MarkazManualRequestService::class)->dispatchPending();
        app(MarkazManualRequestService::class)->dispatchPending();
        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame(0, MarkazSyncRequestUnit::whereNull('dispatched_at')->count());
    }

    public function test_expired_queued_work_is_closed_without_importing_and_a_new_request_can_be_submitted(): void
    {
        $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted();
        $this->travel(6)->hours();
        app(MarkazManualRequestService::class)->dispatchPending();
        $this->assertSame('failed', MarkazSyncRequest::sole()->status);
        $this->work();
        Http::assertNothingSent();
        $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted();
    }

    public function test_timeout_closes_only_linked_running_logs_and_finishes_request(): void
    {
        $request = app(MarkazManualRequestService::class)->create($this->platform->id, $this->account->id, 'downloader', '2026-11-25', '2026-11-25');
        $unit = $request->units()->sole();
        $log = SyncLog::create(['platform_id' => $this->platform->id, 'sync_type' => 'downloader', 'trigger_type' => 'manual', 'status' => 'running', 'started_at' => now(), 'records_fetched' => 1]);
        $other = $log->replicate();
        $other->save();
        app(MarkazManualRequestService::class)->started($unit->id, $log);
        $job = new SyncMarkazUnit($this->platform->id, 'downloader', '2026-11-25', '2026-11-25', now()->startOfHour()->toIso8601String(), 'manual', requestUnitId: $unit->id);
        $job->failed(new RuntimeException('synthetic timeout'));
        $this->assertSame('partial', $log->refresh()->status);
        $this->assertSame('running', $other->refresh()->status);
        $this->assertSame('failed', $request->refresh()->status);
    }

    public function test_dispatch_error_response_reports_persisted_request_without_exposing_infrastructure_details(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('private infrastructure detail'));
        $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertStatus(503)
            ->assertJsonPath('code', 'markaz_manual_dispatch_error')->assertJsonPath('request_id', 1)->assertDontSee('private infrastructure detail');
        $this->getJson('/api/markaz/requests')->assertOk()->assertJsonPath('data.0.status', 'queued');
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_duplicate_success_callbacks_do_not_change_totals_or_finish_time(): void
    {
        $id = $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        $request = MarkazSyncRequest::findOrFail($id);
        $unit = $request->units()->sole();
        app(MarkazManualRequestService::class)->succeeded($unit->id);
        $finish = $request->refresh()->finished_at->toIso8601String();
        $this->travel(5)->minutes();
        app(MarkazManualRequestService::class)->succeeded($unit->id);
        app(MarkazManualRequestService::class)->failed($unit->id);
        $this->getJson('/api/markaz/requests/'.$id)->assertJsonPath('data.total', 1)->assertJsonPath('data.succeeded', 1)->assertJsonPath('data.failed', 0);
        $this->assertSame($finish, $request->refresh()->finished_at->toIso8601String());
    }

    public function test_request_list_survives_reopening_filters_paginates_and_never_exposes_raw_error(): void
    {
        foreach (range(1, 11) as $index) {
            MarkazSyncRequest::create(['platform_id' => $this->platform->id, 'requested_by' => $this->account->id, 'dataset' => 'transaction',
                'date_from' => '2026-11-25', 'date_to' => '2026-11-25', 'cycle_at' => now(), 'status' => 'success']);
        }
        $id = $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        Http::fake(['*' => Http::response(['message' => 'private-data token-value'], 401)]);
        $this->work();
        $this->getJson('/api/markaz/requests')->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 12);
        $this->getJson('/api/markaz/requests?page=2')->assertJsonCount(2, 'data');
        $other = Platform::factory()->create();
        $this->getJson('/api/markaz/requests?platform_id='.$other->id)->assertJsonCount(0, 'data');
        $this->getJson('/api/markaz/requests/'.$id)->assertOk()->assertDontSee('private-data')->assertDontSee('token-value');
        $this->actingAs($this->user('FRL', 'freelancer'));
        $this->getJson('/api/markaz/requests')->assertForbidden();
        $this->getJson('/api/markaz/requests/'.$id)->assertForbidden();
        $this->postJson('/api/markaz/resync', [])->assertForbidden();
    }

    public function test_request_past_the_time_limit_is_marked_expired_and_stops_blocking_even_when_the_scheduler_never_runs(): void
    {
        $old = $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        $this->travel(6)->hours();

        // No scheduler tick and no dispatchPending(): the new submission itself runs the expiry check.
        $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted();

        $expired = MarkazSyncRequest::findOrFail($old);
        $this->assertSame('failed', $expired->status, 'the failure status stays');
        $this->assertNotNull($expired->expired_at);
        $this->assertSame('failed', $expired->units()->sole()->status);
        $this->getJson("/api/markaz/requests/{$old}")->assertOk()->assertJsonPath('data.expired', true)->assertJsonPath('data.status', 'failed');
        $this->getJson('/api/markaz/requests')->assertJsonCount(1, 'active_requests');
    }

    public function test_opening_the_list_expires_a_stuck_request_so_the_form_is_not_blocked(): void
    {
        $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted();
        $this->getJson('/api/markaz/requests')->assertJsonCount(1, 'active_requests')->assertJsonPath('data.0.expired', false);

        $this->travel(6)->hours();

        $this->getJson('/api/markaz/requests')->assertOk()
            ->assertJsonCount(0, 'active_requests')->assertJsonPath('data.0.expired', true)->assertJsonPath('data.0.status', 'failed');
    }

    public function test_request_inside_the_time_limit_still_blocks_with_the_exact_message_and_is_not_expired(): void
    {
        $id = $this->submit()->assertAccepted()->json('request_id');
        $this->travel(5)->hours();

        $this->submit(['dataset' => 'downloader'])->assertUnprocessable()
            ->assertJsonPath('errors.platform_id.0', "Platform ini masih memiliki permintaan aktif #{$id}. Lihat daftar permintaan.");
        $this->assertNull(MarkazSyncRequest::findOrFail($id)->expired_at);
        $this->assertSame('queued', MarkazSyncRequest::findOrFail($id)->status);
    }

    public function test_expired_token_is_refused_with_a_clear_action_and_no_request_is_created_or_sent(): void
    {
        MarkazApiToken::query()->delete();
        MarkazApiToken::create(['token' => 'synthetic-key', 'expires_at' => now()->subDay()]);

        $this->submit()->assertUnprocessable()
            ->assertJsonPath('errors.integration.0', 'Token Markaz kedaluwarsa. Perbarui token sebelum menarik ulang data.');

        $this->assertDatabaseCount('markaz_sync_requests', 0);
        Http::assertNothingSent();
    }

    public function test_rejected_token_in_a_job_shows_the_token_message_not_a_generic_failure(): void
    {
        $id = $this->submit(['dataset' => 'downloader', 'date_from' => '2026-11-25'])->assertAccepted()->json('request_id');
        Http::fake(['*' => Http::response([], 401)]);
        $this->work();

        $detail = $this->getJson("/api/markaz/requests/{$id}")->assertOk()->json('data');
        $this->assertSame('failed', $detail['status']);
        $this->assertSame('Token Markaz kedaluwarsa. Perbarui token sebelum menarik ulang data.', $detail['units'][0]['logs'][0]['error']);
    }
}
