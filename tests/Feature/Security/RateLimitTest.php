<?php

namespace Tests\Feature\Security;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    private Account $admin;

    private Account $manager;

    private Account $staff;

    private Account $freelance;

    private Platform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-24 14:00:00', 'Asia/Jakarta'));
        $this->seed(DatabaseSeeder::class);

        $this->division = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->platform = Platform::create(['slug' => 'jadiasn', 'name' => 'JadiASN']);

        $this->admin = Account::where('username', 'admin')->firstOrFail();
        $this->manager = $this->makeAccount(Role::MANAGER, 'mgr.rl');
        $this->staff = $this->makeAccount(Role::EMPLOYEE, 'emp.rl');
        $this->freelance = $this->makeAccount(Role::FREELANCE, 'frl.rl');
    }

    private function makeAccount(string $roleCode, string $username, bool $active = true): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $roleCode)->value('id'),
            'division_id' => $this->division->id,
            'fullname' => 'User '.$username,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => $active,
        ]);
    }

    private function assertIndonesianTooManyRequests(TestResponse $response): void
    {
        $response->assertTooManyRequests()->assertHeader('Retry-After');
        $retryAfter = (int) $response->headers->get('Retry-After');
        $this->assertGreaterThanOrEqual(1, $retryAfter);
        $this->assertMatchesRegularExpression(
            '/^Terlalu banyak permintaan\. Coba lagi dalam \d+ detik\.$/',
            (string) $response->json('message'),
        );
    }

    public function test_login_rate_limits_username_plus_ip_at_5_and_ip_at_30_with_normalization_and_recovery(): void
    {
        // 5 attempts on the same username (case-insensitive + trimmed) from one IP hit 429 on 6th.
        $variants = ['admin', 'Admin', ' ADMIN ', 'aDmIn', 'admin'];
        foreach ($variants as $username) {
            $this->postJson('/api/login', ['username' => $username, 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->assertIndonesianTooManyRequests(
            $this->postJson('/api/login', ['username' => 'admin', 'password' => 'Uji-Admin-1']),
        );

        // Another username from the same IP is NOT blocked by admin's username+IP bucket.
        $this->postJson('/api/login', ['username' => 'emp.rl', 'password' => 'Secret123!'])->assertOk();

        // Same username from a different IP is NOT blocked.
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.2'])
            ->postJson('/api/login', ['username' => 'admin', 'password' => 'Uji-Admin-1'])
            ->assertOk();

        // Total 30 attempts per IP across distinct usernames blocks the 31st from that IP.
        // The 6th attempt for admin threw at limit 1 before incrementing limit 2, so limit 2 has 6 hits so far (5 admin + 1 emp.rl).
        for ($i = 1; $i <= 24; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->postJson('/api/login', ['username' => "other.user{$i}", 'password' => 'wrong'])
                ->assertUnprocessable();
        }
        $this->assertIndonesianTooManyRequests(
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->postJson('/api/login', ['username' => 'fresh.user', 'password' => 'wrong']),
        );

        // Non-string username hits IP bucket cleanly without 500 error.
        $this->assertIndonesianTooManyRequests(
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->postJson('/api/login', ['username' => ['nested'], 'password' => 'wrong']),
        );

        // After window expires (61s), login works again.
        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson('/api/login', ['username' => 'admin', 'password' => 'Uji-Admin-1'])
            ->assertOk();
    }

    public function test_all_four_xlsx_exports_share_5_per_minute_account_limit_with_isolation_and_recovery(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('Ekstensi PHP zip tidak aktif: file XLSX tidak bisa dibuat di lingkungan ini.');
        }

        $endpoints = [
            '/api/promo-analysis/export?year=2026&month=9',
            '/api/performance/export?format=xlsx&year=2026&month=9',
            '/api/performance/export/dashboard?preset=last_7_days',
            '/api/performance/transactions/export?year=2026&month=9',
            '/api/promo-analysis/export?year=2026&month=9',
        ];

        // Guest receives 401 before rate limit.
        foreach (range(1, 6) as $attempt) {
            $this->getJson('/api/promo-analysis/export?year=2026&month=9')->assertUnauthorized();
        }

        // Inactive account receives 403 before throttle and does not burn quota.
        $inactive = $this->makeAccount(Role::EMPLOYEE, 'inactive.exp', false);
        foreach (range(1, 6) as $attempt) {
            $this->actingAs($inactive)->getJson('/api/performance/transactions/export?year=2026&month=9')->assertForbidden();
        }

        // 5 exports across all 4 endpoints succeed for manager; 6th returns 429 regardless of which export endpoint is called.
        foreach ($endpoints as $url) {
            $this->actingAs($this->manager)->get($url)->assertOk();
        }
        foreach ([
            '/api/promo-analysis/export?year=2026&month=9',
            '/api/performance/export?format=xlsx&year=2026&month=9',
            '/api/performance/export/dashboard?preset=last_7_days',
            '/api/performance/transactions/export?year=2026&month=9',
        ] as $blockedUrl) {
            $this->assertIndonesianTooManyRequests(
                $this->actingAs($this->manager)->getJson($blockedUrl),
            );
        }

        // Another account is NOT blocked.
        $this->actingAs($this->staff)->get('/api/performance/export?format=xlsx&year=2026&month=9')->assertOk();

        // After 61 seconds, manager can export again.
        $this->travel(61)->seconds();
        $this->actingAs($this->manager)->get('/api/performance/transactions/export?year=2026&month=9')->assertOk();
    }

    public function test_promo_bulk_is_limited_to_5_per_minute_per_account_after_authorization(): void
    {
        // Guest gets 401 and Freelance gets 403 without hitting 429.
        foreach (range(1, 6) as $attempt) {
            $this->postJson('/api/promo-codes/bulk', ['rows' => []])->assertUnauthorized();
        }
        foreach (range(1, 6) as $attempt) {
            $this->actingAs($this->freelance)
                ->postJson('/api/promo-codes/bulk', ['rows' => [['code' => 'FRL'.$attempt, 'platform_id' => $this->platform->id]]])
                ->assertForbidden();
        }

        // Reset auth state before staff tests; 5 calls succeed, 6th gets 429.
        foreach (range(1, 5) as $attempt) {
            $this->actingAs($this->staff)
                ->postJson('/api/promo-codes/bulk', ['rows' => [['code' => "BULK{$attempt}", 'platform_id' => $this->platform->id]]])
                ->assertOk();
        }
        $this->assertIndonesianTooManyRequests(
            $this->actingAs($this->staff)
                ->postJson('/api/promo-codes/bulk', ['rows' => [['code' => 'BULK6', 'platform_id' => $this->platform->id]]]),
        );

        // Manager account is NOT blocked.
        $this->actingAs($this->manager)
            ->postJson('/api/promo-codes/bulk', ['rows' => [['code' => 'MGRBULK1', 'platform_id' => $this->platform->id]]])
            ->assertOk();

        // Recovers after 61s.
        $this->travel(61)->seconds();
        $this->actingAs($this->staff)
            ->postJson('/api/promo-codes/bulk', ['rows' => [['code' => 'BULK7', 'platform_id' => $this->platform->id]]])
            ->assertOk();
    }

    public function test_task_evidence_upload_is_limited_to_20_per_minute_per_account_after_authorization(): void
    {
        $otherPic = $this->makeAccount(Role::EMPLOYEE, 'other.pic');
        $taskA = Task::factory()->withPics($this->staff)->create([
            'division_id' => $this->division->id,
            'creator_id' => $this->manager->id,
            'status' => TaskStatus::InProgress,
        ]);
        $taskB = Task::factory()->withPics($otherPic)->create([
            'division_id' => $this->division->id,
            'creator_id' => $this->manager->id,
            'status' => TaskStatus::InProgress,
        ]);

        // Unauthorized non-PIC gets 403 even beyond 20 attempts (never 429).
        foreach (range(1, 21) as $attempt) {
            $this->actingAs($otherPic)
                ->postJson("/api/tasks/{$taskA->id}/evidences", ['url' => "https://example.com/nope/{$attempt}"])
                ->assertForbidden();
        }

        // Active PIC succeeds 20 times; 21st gets 429.
        foreach (range(1, 20) as $attempt) {
            $this->actingAs($this->staff)
                ->postJson("/api/tasks/{$taskA->id}/evidences", ['url' => "https://example.com/ok/{$attempt}"])
                ->assertCreated();
        }
        $this->assertIndonesianTooManyRequests(
            $this->actingAs($this->staff)
                ->postJson("/api/tasks/{$taskA->id}/evidences", ['url' => 'https://example.com/ok/21']),
        );

        // Other PIC is NOT blocked on their task (even though otherPic failed 403 21 times on taskA).
        $this->actingAs($otherPic)
            ->postJson("/api/tasks/{$taskB->id}/evidences", ['url' => 'https://example.com/pic-b/1'])
            ->assertCreated();

        // Recovers after 61s.
        $this->travel(61)->seconds();
        $this->actingAs($this->staff)
            ->postJson("/api/tasks/{$taskA->id}/evidences", ['url' => 'https://example.com/ok/22'])
            ->assertCreated();
    }

    public function test_markaz_token_change_is_limited_to_5_per_minute_per_account_after_authorization(): void
    {
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database']);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['status' => true, 'data' => ['date' => '2026-11-24', 'total' => 0, 'is_final' => false]])]);

        $body = ['token' => 'secret-token', 'expires_at' => '2026-12-01', 'platform_id' => $this->platform->id];

        // Guest 401 & Freelance 403 happen before throttle.
        foreach (range(1, 6) as $attempt) {
            $this->postJson('/api/markaz/token', $body)->assertUnauthorized();
        }
        foreach (range(1, 6) as $attempt) {
            $this->actingAs($this->freelance)->postJson('/api/markaz/token', $body)->assertForbidden();
        }

        // Manager succeeds 5 times; 6th returns 429.
        foreach (range(1, 5) as $attempt) {
            $this->actingAs($this->manager)->postJson('/api/markaz/token', $body)->assertOk();
        }
        $this->assertIndonesianTooManyRequests(
            $this->actingAs($this->manager)->postJson('/api/markaz/token', $body),
        );

        // Admin is NOT blocked.
        $this->actingAs($this->admin)->postJson('/api/markaz/token', $body)->assertOk();

        // Recovers after 61s.
        $this->travel(61)->seconds();
        $this->actingAs($this->manager)->postJson('/api/markaz/token', $body)->assertOk();
    }
}
