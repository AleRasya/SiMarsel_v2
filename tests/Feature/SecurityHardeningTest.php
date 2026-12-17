<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            $this->get($url)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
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
}
