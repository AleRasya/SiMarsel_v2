<?php

namespace Tests\Feature\Auth;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_seeder_creates_default_admin_account(): void
    {
        $account = Account::where('username', 'admin')->first();

        $this->assertNotNull($account);
        $this->assertSame('ADM', $account->role->code_role);
        $this->assertNull($account->division_id);
        $this->assertTrue(Hash::check('Uji-Admin-1', $account->password));
    }

    public function test_an_inactive_account_cannot_log_in(): void
    {
        $account = Account::where('username', 'admin')->first();
        $account->update(['password' => 'Rahasia123!', 'is_active' => false]);

        $this->postJson('/api/login', ['username' => 'admin', 'password' => 'Rahasia123!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username' => 'Akun Anda nonaktif. Hubungi Admin.']);

        $this->assertGuest();
    }

    public function test_csrf_cookie_endpoint_sets_xsrf_token(): void
    {
        $this->get('/api/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_account_can_login_with_valid_credentials(): void
    {
        $this->get('/api/csrf-cookie');
        $oldSessionId = session()->getId();

        $this->postJson('/api/login', [
            'username' => 'admin',
            'password' => 'Uji-Admin-1',
        ])
            ->assertOk()
            ->assertJson([
                'message' => 'Login berhasil.',
                'data' => [
                    'fullname' => 'Admin',
                    'username' => 'admin',
                    'role' => ['code_role' => 'ADM', 'name' => 'Admin'],
                    'division' => null,
                ],
            ])
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs(Account::where('username', 'admin')->first());
        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_wrong_password_returns_error_message(): void
    {
        $this->postJson('/api/login', [
            'username' => 'admin',
            'password' => 'wrong-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_unknown_username_returns_same_error_message(): void
    {
        $this->postJson('/api/login', [
            'username' => 'nobody',
            'password' => 'Uji-Admin-1',
        ])->assertJsonValidationErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_username_format_is_validated(): void
    {
        $this->postJson('/api/login', [
            'username' => 'ab',
            'password' => 'Uji-Admin-1',
        ])->assertJsonValidationErrors('username');

        $this->postJson('/api/login', [
            'username' => 'man ager!',
            'password' => 'Uji-Admin-1',
        ])->assertJsonValidationErrors('username');

        $this->assertGuest();
    }

    public function test_username_and_password_are_required(): void
    {
        $this->postJson('/api/login', [])
            ->assertJsonValidationErrors(['username', 'password']);
    }

    public function test_login_is_throttled_after_too_many_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['username' => 'admin', 'password' => 'wrong-password']);
        }

        $response = $this->postJson('/api/login', ['username' => 'admin', 'password' => 'Uji-Admin-1'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->assertMatchesRegularExpression(
            '/^Terlalu banyak permintaan\. Coba lagi dalam \d+ detik\.$/',
            (string) $response->json('message'),
        );
    }

    public function test_authenticated_account_can_logout(): void
    {
        $account = Account::where('username', 'admin')->first();

        $this->actingAs($account)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJson(['message' => 'Logout berhasil.']);

        $this->assertGuest();
    }

    public function test_guest_cannot_logout(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();
        $this->post('/api/logout')->assertUnauthorized();
    }

    #[DataProvider('greetingHours')]
    public function test_login_page_greets_by_wib_hour(string $time, string $greeting): void
    {
        $this->travelTo(Carbon::parse($time, 'Asia/Jakarta'));

        $this->get('/login')->assertOk()->assertSee('aria-label="'.$greeting.'"', false);
    }

    /** @return array<int, array{string, string}> */
    public static function greetingHours(): array
    {
        return [
            ['03:59', 'Selamat malam.'],
            ['04:00', 'Selamat pagi.'],
            ['10:59', 'Selamat pagi.'],
            ['11:00', 'Selamat siang.'],
            ['14:59', 'Selamat siang.'],
            ['15:00', 'Selamat sore.'],
            ['17:59', 'Selamat sore.'],
            ['18:00', 'Selamat malam.'],
        ];
    }
}
