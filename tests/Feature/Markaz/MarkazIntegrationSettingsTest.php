<?php

namespace Tests\Feature\Markaz;

use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\Role;
use App\Models\SyncLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarkazIntegrationSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-24 14:00:00', 'Asia/Jakarta'));
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database']);
        Http::preventStrayRequests();
    }

    private function account(string $role = 'MGR', bool $active = true): Account
    {
        return Account::create(['role_id' => Role::firstOrCreate(['code_role' => $role], ['name' => $role])->id,
            'username' => 'test-'.$role, 'fullname' => 'Test account', 'password' => 'secret1234', 'is_active' => $active]);
    }

    private function platform(): Platform
    {
        return Platform::create(['slug' => 'jadiasn', 'name' => 'JadiASN']);
    }

    public static function allowedRoles(): array
    {
        return [['ADM'], ['MGR'], ['EMP'], ['SPV']];
    }

    #[DataProvider('allowedRoles')]
    public function test_authorized_roles_can_monitor_and_reach_forms(string $role): void
    {
        $this->actingAs($this->account($role));
        $this->getJson('/api/markaz')->assertOk()->assertJsonPath('integration.state', 'missing');
        $this->getJson('/api/markaz/requests')->assertOk();
        $this->get('/markaz')->assertOk()->assertSee('Token koneksi')->assertSee('Riwayat teknis sinkronisasi');
        $this->get('/settings?tab=markaz')->assertRedirect('/markaz');
        $this->postJson('/api/markaz/token', [])->assertUnprocessable();
        $this->postJson('/api/markaz/resync', [])->assertUnprocessable();
    }

    public function test_freelance_cannot_read_or_mutate_integration_even_through_direct_urls(): void
    {
        $this->actingAs($this->account('FRL'));
        $this->get('/settings')->assertOk()->assertDontSee('Token koneksi');
        $this->get('/settings?tab=markaz')->assertForbidden();
        $this->get('/markaz')->assertForbidden();
        $this->getJson('/api/markaz')->assertForbidden();
        $this->postJson('/api/markaz/token', [])->assertForbidden();
        $this->postJson('/api/markaz/resync', [])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_guest_and_inactive_account_cannot_access_integration(): void
    {
        $this->getJson('/api/markaz')->assertUnauthorized();
        $this->actingAs($this->account('ADM', false))->getJson('/api/markaz')->assertForbidden();
    }

    public function test_candidate_token_is_validated_then_replaces_encrypted_secret_without_exposing_it(): void
    {
        $platform = $this->platform();
        MarkazApiToken::create(['token' => 'old-secret', 'expires_at' => now()->addDay()]);
        Http::fake(['*' => Http::response(['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => false]])]);
        $this->actingAs($this->account())->postJson('/api/markaz/token', ['token' => 'new-secret', 'expires_at' => '2026-12-01', 'platform_id' => $platform->id])
            ->assertOk()->assertJsonPath('integration.last_check.applies_to_active_token', true)->assertDontSee('new-secret')->assertDontSee('old-secret');
        $this->assertSame('new-secret', MarkazApiToken::sole()->token);
        $this->assertNotSame('new-secret', DB::table('markaz_api_tokens')->value('token'));
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'new-secret'));
        $this->assertDatabaseCount('downloaders', 0);
        $this->getJson('/api/markaz')->assertDontSee('new-secret')->assertDontSee('old-secret');
    }

    public function test_rejected_token_keeps_previous_token_and_reports_field_error(): void
    {
        $platform = $this->platform();
        MarkazApiToken::create(['token' => 'old-secret', 'expires_at' => now()->addDay()]);
        Http::fake(['*' => Http::response(['message' => 'private upstream content'], 401)]);
        $this->actingAs($this->account())->postJson('/api/markaz/token', ['token' => 'bad-secret', 'expires_at' => '2026-12-01', 'platform_id' => $platform->id])
            ->assertUnprocessable()->assertJsonValidationErrors('token')->assertDontSee('private upstream content');
        $this->assertSame('old-secret', MarkazApiToken::sole()->token);
        $this->getJson('/api/markaz')->assertJsonPath('integration.last_check.status', 'failed')->assertJsonPath('integration.last_check.applies_to_active_token', false);
    }

    public function test_token_connection_failure_is_sanitized_and_does_not_retry_in_http_request(): void
    {
        $platform = $this->platform();
        Http::fake(['*' => Http::response(['message' => 'upstream secret'], 503)]);
        $this->actingAs($this->account())->postJson('/api/markaz/token', ['token' => 'bad-secret', 'expires_at' => '2026-12-01', 'platform_id' => $platform->id])
            ->assertStatus(503)->assertJsonPath('code', 'markaz_connection_error')->assertDontSee('upstream secret');
        Http::assertSentCount(1);
        $this->assertDatabaseCount('markaz_api_tokens', 0);
    }

    public function test_manual_resync_queues_units_without_http_calls_or_snapshot_publication_and_deduplicates(): void
    {
        Queue::fake();
        $platform = $this->platform();
        MarkazApiToken::create(['token' => 'secret', 'expires_at' => now()->addDay()]);
        $this->actingAs($this->account());
        $body = ['platform_id' => $platform->id, 'dataset' => 'both', 'date_from' => '2026-11-22', 'date_to' => '2026-11-24'];
        $this->postJson('/api/markaz/resync', $body)->assertAccepted()->assertJsonPath('queued', 4)->assertJsonPath('already_queued', 0);
        $this->postJson('/api/markaz/resync', $body)->assertUnprocessable()->assertJsonValidationErrors('platform_id');
        Queue::assertPushed(SyncMarkazUnit::class, 4);
        Queue::assertPushed(SyncMarkazUnit::class, fn ($job) => $job->queue === 'markaz-manual' && $job->trigger === 'manual' && ! $job->publishSnapshots);
        Http::assertNothingSent();
        $this->assertDatabaseCount('dashboard_snapshots', 0);
    }

    public function test_resync_validates_dates_dataset_platform_and_token_before_dispatch(): void
    {
        Queue::fake();
        $platform = $this->platform();
        $this->actingAs($this->account());
        $this->postJson('/api/markaz/resync', ['platform_id' => 999, 'dataset' => 'unknown', 'date_from' => '2023-01-01', 'date_to' => '2027-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors(['platform_id', 'dataset', 'date_from', 'date_to']);
        $this->postJson('/api/markaz/resync', ['platform_id' => $platform->id, 'dataset' => 'transaction', 'date_from' => '2026-11-24', 'date_to' => '2026-11-23'])
            ->assertUnprocessable()->assertJsonValidationErrors('date_to');
        $this->postJson('/api/markaz/resync', ['platform_id' => $platform->id, 'dataset' => 'transaction', 'date_from' => '2026-11-24', 'date_to' => '2026-11-24'])
            ->assertUnprocessable()->assertJsonValidationErrors('integration');
        Queue::assertNothingPushed();
    }

    public function test_manual_resync_real_queue_is_consumed_and_unique_reservation_released(): void
    {
        $platform = $this->platform();
        MarkazApiToken::create(['token' => 'secret', 'expires_at' => now()->addDay()]);
        Http::fake(['*' => Http::response(['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => false]])]);
        $this->actingAs($this->account());
        $body = ['platform_id' => $platform->id, 'dataset' => 'downloader', 'date_from' => '2026-11-24', 'date_to' => '2026-11-24'];
        $this->postJson('/api/markaz/resync', $body)->assertAccepted()->assertJsonPath('queued', 1);
        Http::assertNothingSent();
        $this->getJson('/api/markaz')->assertJsonPath('queue.pending', 1);
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-sync,markaz-manual', '--once' => true, '--timeout' => 900])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame('success', SyncLog::sole()->status);
        $this->assertSame('manual', SyncLog::sole()->trigger_type);
        $this->postJson('/api/markaz/resync', $body)->assertAccepted()->assertJsonPath('queued', 1);
    }

    public function test_expired_token_cannot_queue_work_and_today_expiry_is_valid_until_end_of_day(): void
    {
        Queue::fake();
        $platform = $this->platform();
        MarkazApiToken::create(['token' => 'expired', 'expires_at' => now()->subMinute()]);
        $this->actingAs($this->account())->postJson('/api/markaz/resync', ['platform_id' => $platform->id, 'dataset' => 'downloader', 'date_from' => '2026-11-24', 'date_to' => '2026-11-24'])
            ->assertUnprocessable()->assertJsonValidationErrors('integration');
        $this->getJson('/api/markaz')->assertJsonPath('integration.state', 'expired');
        Queue::assertNothingPushed();
        Http::fake(['*' => Http::response(['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => false]])]);
        $this->postJson('/api/markaz/token', ['token' => 'new-secret', 'expires_at' => '2026-11-24', 'platform_id' => $platform->id])
            ->assertOk()->assertJsonPath('integration.state', 'expiring');
        $this->assertSame('2026-11-24 23:59:59', MarkazApiToken::sole()->expires_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
    }

    public function test_monitoring_filters_paginates_and_hides_raw_failure_details(): void
    {
        $platform = $this->platform();
        foreach (range(1, 21) as $index) {
            SyncLog::create(['platform_id' => $platform->id, 'sync_type' => 'transaction', 'trigger_type' => 'manual', 'status' => 'partial',
                'date_from' => '2026-11-24', 'date_to' => '2026-11-24', 'error_message' => 'private-secret customer@example.com reason=http_error', 'started_at' => now()]);
        }
        $this->actingAs($this->account())->getJson('/api/markaz?dataset=transaction&status=partial&platform_id='.$platform->id)
            ->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 21)->assertDontSee('private-secret')->assertDontSee('customer@example.com');
        $this->getJson('/api/markaz?dataset=downloader')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/markaz?page=2')->assertOk()->assertJsonCount(1, 'data');
    }
}
