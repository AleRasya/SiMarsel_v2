<?php

namespace Tests\Feature\Account;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Switch Status di tabel akun hanya mengirim is_active ke endpoint update.
 */
class AccountStatusToggleTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();
        $this->employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Staff Uji',
            'username' => 'staff.uji',
            'password' => 'Staff123!',
        ]);
    }

    public function test_admin_can_deactivate_and_reactivate_an_account_with_is_active_only(): void
    {
        $this->actingAs($this->admin)
            ->putJson("/api/accounts/{$this->employee->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->assertFalse($this->employee->fresh()->is_active);

        $this->actingAs($this->admin)
            ->putJson("/api/accounts/{$this->employee->id}", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
        $this->assertTrue($this->employee->fresh()->is_active);
    }

    public function test_an_account_cannot_deactivate_itself(): void
    {
        $this->actingAs($this->admin)
            ->putJson("/api/accounts/{$this->admin->id}", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_is_active_must_be_boolean(): void
    {
        $this->actingAs($this->admin)
            ->putJson("/api/accounts/{$this->employee->id}", ['is_active' => 'mungkin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
    }
}
