<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_responses_carry_security_headers(): void
    {
        foreach (['/login', '/api/tasks'] as $url) {
            $response = $this->get($url)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

            $this->assertFalse($response->headers->has('Strict-Transport-Security'));
        }

        // RejectNullBytes 422 responses also retain security headers.
        $nulResponse = $this->actingAs(Account::where('username', 'admin')->firstOrFail())
            ->getJson('/api/tasks?x=%00')
            ->assertUnprocessable()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $this->assertFalse($nulResponse->headers->has('Strict-Transport-Security'));
    }

    public function test_hsts_header_is_sent_only_in_production_https(): void
    {
        $previousEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            // Production plain HTTP must NOT emit HSTS.
            $httpResponse = $this->get('http://localhost/login');
            $this->assertFalse($httpResponse->headers->has('Strict-Transport-Security'));

            // Production HTTPS emits HSTS alongside CSP frame-ancestors 'self'.
            $httpsResponse = $this->get('https://localhost/login')
                ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
            $this->assertNotNull($httpsResponse);
        } finally {
            $this->app['env'] = $previousEnv;
        }
    }

    public function test_cors_allows_only_the_app_origin(): void
    {
        // A single allowed origin is always echoed; the browser blocks any origin that does not match it.
        $this->getJson('/api/tasks', ['Origin' => 'https://evil.example'])
            ->assertHeader('Access-Control-Allow-Origin', config('app.url'));
    }

    public function test_admin_seeder_refuses_to_run_without_a_password(): void
    {
        Account::where('username', 'admin')->delete();
        $previous = getenv('SEED_ADMIN_PASSWORD');
        putenv('SEED_ADMIN_PASSWORD=');
        unset($_ENV['SEED_ADMIN_PASSWORD'], $_SERVER['SEED_ADMIN_PASSWORD']);

        try {
            $this->expectException(RuntimeException::class);
            $this->seed(AccountSeeder::class);
        } finally {
            putenv("SEED_ADMIN_PASSWORD={$previous}");
            $_ENV['SEED_ADMIN_PASSWORD'] = $_SERVER['SEED_ADMIN_PASSWORD'] = $previous;
        }
    }

    public function test_reseeding_keeps_the_existing_admin_account(): void
    {
        $admin = Account::where('username', 'admin')->firstOrFail();
        $role = Role::where('code_role', '!=', Role::ADMIN)->firstOrFail();
        $division = Division::create(['code_division' => 'HR', 'name' => 'Human Resource']);
        $admin->update(['password' => 'Rotasi-Admin-2', 'role_id' => $role->id, 'division_id' => $division->id]);

        $this->seed(AccountSeeder::class);

        $admin->refresh();
        $this->assertTrue(Hash::check('Rotasi-Admin-2', $admin->password));
        $this->assertSame($role->id, $admin->role_id);
        $this->assertSame($division->id, $admin->division_id);
    }

    public function test_a_nul_byte_in_a_date_filter_is_a_validation_error(): void
    {
        $this->actingAs(Account::where('username', 'admin')->firstOrFail())
            ->getJson('/api/tasks/schedule?from=2026-12%00-01&to=2026-12-31')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('from');
    }

    public function test_nul_bytes_in_keys_nested_json_and_upload_filenames_return_422_without_raw_nul(): void
    {
        $admin = Account::where('username', 'admin')->firstOrFail();

        // Query key containing NUL byte and NUL-only value before TrimStrings.
        foreach (['/api/tasks?bad%00key=1', '/api/tasks?x=%00'] as $url) {
            $resp = $this->actingAs($admin)->getJson($url)->assertUnprocessable();
            $this->assertStringNotContainsString("\0", $resp->getContent());
            $resp->assertJsonPath('message', 'Input tidak boleh berisi karakter NUL.');
        }

        // Top-level and nested JSON keys containing NUL byte.
        $topJson = $this->actingAs($admin)
            ->postJson('/api/divisions', ["name\0key" => 'Marketing', 'code_division' => 'MKT'])
            ->assertUnprocessable();
        $this->assertStringNotContainsString("\0", $topJson->getContent());
        $topJson->assertJsonValidationErrors('namekey');

        $nestedJson = $this->actingAs($admin)
            ->postJson('/api/promo-codes/bulk', ['rows' => [["code\0" => 'ABC', 'platform_id' => 1]]])
            ->assertUnprocessable();
        $this->assertStringNotContainsString("\0", $nestedJson->getContent());
        $nestedJson->assertJsonValidationErrors('rows.0.code');

        // Form field key and nested uploaded filename containing NUL byte.
        $formResp = $this->actingAs($admin)
            ->post('/api/divisions', ["bad\0field" => 'Ops'], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->assertStringNotContainsString("\0", $formResp->getContent());
        $formResp->assertJsonValidationErrors('badfield');

        $fileResp = $this->actingAs($admin)
            ->post('/api/tasks/1/evidences', [
                'file' => UploadedFile::fake()->create("evil\0.pdf", 10, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
        $this->assertStringNotContainsString("\0", $fileResp->getContent());

        $nestedFileResp = $this->actingAs($admin)
            ->post('/api/tasks/1/evidences', [
                'attachments' => [UploadedFile::fake()->create("nested\0.pdf", 10, 'application/pdf')],
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments.0');
        $this->assertStringNotContainsString("\0", $nestedFileResp->getContent());
    }

    public function test_inactive_account_is_rejected_and_session_invalidated_before_model_binding(): void
    {
        config(['session.driver' => 'database']);

        $employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Staff Nonaktif H07',
            'username' => 'inactive.h07',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        // Real HTTP login session cookie, then account gets deactivated while session is open.
        $login = $this->postJson('/api/login', ['username' => 'inactive.h07', 'password' => 'Secret123!'])->assertOk();
        $cookie = $login->getCookie(config('session.cookie'))->getValue();
        $employee->updateQuietly(['is_active' => false]);

        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        // Calling non-existent model-bound routes must return 403 (EnsureAccountIsActive), NEVER 404 (SubstituteBindings).
        $this->withCredentials()
            ->withCookie(config('session.cookie'), $cookie)
            ->getJson('/api/tasks/999999')
            ->assertForbidden()
            ->assertJsonPath('message', 'Akun Anda nonaktif. Hubungi Admin.');
        $this->assertGuest();

        // Subsequent request with the same invalidated cookie gets 401.
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->withCredentials()
            ->withCookie(config('session.cookie'), $cookie)
            ->getJson('/api/creative-desk/contents/999999')
            ->assertUnauthorized();
    }
}
