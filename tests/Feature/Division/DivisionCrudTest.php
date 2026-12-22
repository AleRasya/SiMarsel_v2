<?php

namespace Tests\Feature\Division;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DivisionCrudTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Account $employee;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::create([
            'role_id' => Role::where('code_role', Role::MANAGER)->value('id'),
            'fullname' => 'Existing Manager',
            'username' => 'manager',
            'password' => 'Manager123!',
        ]);
        $this->employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Existing Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);
        $this->division = Division::create(['code_division' => 'IT', 'name' => 'Information Tech']);
    }

    public function test_division_page_renders_accessible_forms_only_for_manager(): void
    {
        $this->actingAs($this->manager)->get('/settings?tab=divisions')
            ->assertOk()
            ->assertSee('id="create-division-code_division"', false)
            ->assertSee('id="edit-division-code_division"', false)
            ->assertSee('aria-describedby="edit-division-name-help edit-division-name-error"', false)
            ->assertSee('Perbarui kode atau nama divisi. Anggota divisi tidak berubah.')
            ->assertSee('di divisi ini akan menjadi Tanpa Divisi. Akun tetap tersimpan.')
            ->assertSee('Ringkasan Divisi')
            ->assertSee('Keanggotaan divisi')
            ->assertSee('Identitas divisi')
            ->assertSee('id="discard-division-title"', false)
            ->assertSee('id="discard-account-title"', false)
            ->assertSee('aria-describedby="delete-division-identity delete-division-desc delete-division-impact"', false)
            ->assertSee('Divisi ini belum memiliki anggota.');

        $this->actingAs($this->employee)->get('/settings?tab=divisions')
            ->assertOk()
            ->assertDontSee('id="create-division-code_division"', false)
            ->assertDontSee('id="edit-division-code_division"', false)
            ->assertSee('Cari kode atau nama divisi');
    }

    // Akses

    public function test_guest_cannot_access_division_endpoints(): void
    {
        $id = $this->division->id;

        $this->getJson('/api/divisions')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Silakan login terlebih dahulu.']);
        $this->postJson('/api/divisions', ['code_division' => 'FIN', 'name' => 'Finance'])->assertUnauthorized();
        $this->getJson("/api/divisions/{$id}")->assertUnauthorized();
        $this->patchJson("/api/divisions/{$id}", ['name' => 'X'])->assertUnauthorized();
        $this->deleteJson("/api/divisions/{$id}")->assertUnauthorized();

        $this->assertDatabaseCount('divisions', 1);
    }

    public function test_employee_can_list_and_view_divisions(): void
    {
        $this->actingAs($this->employee);

        $this->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code_division', 'IT');
        $this->getJson("/api/divisions/{$this->division->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Information Tech');
    }

    public function test_employee_cannot_create_update_or_delete_divisions(): void
    {
        $id = $this->division->id;
        $this->actingAs($this->employee);

        $this->postJson('/api/divisions', ['code_division' => 'FIN', 'name' => 'Finance'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda tidak memiliki akses untuk melakukan aksi ini.']);
        $this->putJson("/api/divisions/{$id}", ['code_division' => 'X', 'name' => 'X'])->assertForbidden();
        $this->patchJson("/api/divisions/{$id}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/divisions/{$id}")->assertForbidden();

        $this->assertDatabaseCount('divisions', 1);
        $this->assertDatabaseHas('divisions', ['id' => $id, 'name' => 'Information Tech']);
    }

    // Create

    public function test_manager_can_create_a_division(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/divisions', ['code_division' => 'FIN', 'name' => 'Finance'])
            ->assertCreated()
            ->assertJsonPath('message', 'Divisi berhasil dibuat.')
            ->assertJsonPath('data.code_division', 'FIN')
            ->assertJsonPath('data.name', 'Finance');

        $this->assertDatabaseHas('divisions', ['code_division' => 'FIN', 'name' => 'Finance']);
    }

    public function test_create_requires_code_and_name(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/divisions', ['code_division' => '', 'name' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'code_division' => 'Kode divisi wajib diisi.',
                'name' => 'Nama divisi wajib diisi.',
            ]);

        $this->assertDatabaseCount('divisions', 1);
    }

    public function test_create_rejects_duplicate_code_and_name(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/divisions', ['code_division' => 'IT', 'name' => 'Information Tech'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'code_division' => 'Kode divisi sudah digunakan.',
                'name' => 'Nama divisi sudah digunakan.',
            ]);

        $this->assertDatabaseCount('divisions', 1);
    }

    public function test_create_rejects_values_longer_than_column_limits(): void
    {
        $this->actingAs($this->manager)
            ->postJson('/api/divisions', ['code_division' => str_repeat('A', 51), 'name' => str_repeat('a', 26)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'code_division' => 'Kode divisi maksimal 50 karakter.',
                'name' => 'Nama divisi maksimal 25 karakter.',
            ]);
    }

    public function test_created_division_can_be_assigned_to_an_account(): void
    {
        $divisionId = $this->actingAs($this->manager)
            ->postJson('/api/divisions', ['code_division' => 'FIN', 'name' => 'Finance'])
            ->json('data.id');

        $this->patchJson("/api/accounts/{$this->employee->id}", ['division_id' => $divisionId])
            ->assertOk()
            ->assertJsonPath('data.division.code_division', 'FIN');
    }

    // Read

    public function test_manager_can_list_all_divisions(): void
    {
        Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->actingAs($this->manager)
            ->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', [
                'id' => $this->division->id,
                'code_division' => 'IT',
                'name' => 'Information Tech',
                'accounts_count' => 0,
            ])
            ->assertJsonPath('data.1.code_division', 'FIN');
    }

    public function test_manager_can_view_a_division(): void
    {
        $this->actingAs($this->manager)
            ->getJson("/api/divisions/{$this->division->id}")
            ->assertOk()
            ->assertJsonPath('data.code_division', 'IT')
            ->assertJsonPath('data.name', 'Information Tech');
    }

    // Update

    public function test_manager_can_update_only_sent_fields(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("/api/divisions/{$this->division->id}", ['name' => 'IT Support'])
            ->assertOk()
            ->assertJsonPath('message', 'Divisi berhasil diperbarui.')
            ->assertJsonPath('data.code_division', 'IT')
            ->assertJsonPath('data.name', 'IT Support');

        $this->assertDatabaseHas('divisions', ['id' => $this->division->id, 'code_division' => 'IT', 'name' => 'IT Support']);
    }

    public function test_update_allows_keeping_own_code_and_name(): void
    {
        $this->actingAs($this->manager)
            ->putJson("/api/divisions/{$this->division->id}", ['code_division' => 'IT', 'name' => 'Information Tech'])
            ->assertOk();
    }

    public function test_update_rejects_code_and_name_used_by_another_division(): void
    {
        Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->actingAs($this->manager)
            ->patchJson("/api/divisions/{$this->division->id}", ['code_division' => 'FIN', 'name' => 'Finance'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'code_division' => 'Kode divisi sudah digunakan.',
                'name' => 'Nama divisi sudah digunakan.',
            ]);
    }

    public function test_update_rejects_empty_values(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("/api/divisions/{$this->division->id}", ['code_division' => '', 'name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'code_division' => 'Kode divisi wajib diisi.',
                'name' => 'Nama divisi wajib diisi.',
            ]);

        $this->assertDatabaseHas('divisions', ['id' => $this->division->id, 'code_division' => 'IT', 'name' => 'Information Tech']);
    }

    // Delete

    public function test_manager_can_delete_a_division_and_its_accounts_keep_existing(): void
    {
        $this->employee->update(['division_id' => $this->division->id]);

        $this->actingAs($this->manager)
            ->deleteJson("/api/divisions/{$this->division->id}")
            ->assertOk()
            ->assertExactJson(['message' => 'Divisi berhasil dihapus.']);

        $this->assertDatabaseMissing('divisions', ['id' => $this->division->id]);
        $this->assertDatabaseHas('accounts', ['id' => $this->employee->id, 'division_id' => null]);
    }

    // Not found

    public function test_missing_division_returns_404(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/divisions/999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Data tidak ditemukan.']);
        $this->patchJson('/api/divisions/999', ['name' => 'X'])->assertNotFound();
        $this->deleteJson('/api/divisions/999')->assertNotFound();
    }

    public function test_division_list_includes_account_count(): void
    {
        $this->employee->update(['division_id' => $this->division->id]);
        Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->actingAs($this->employee)
            ->getJson('/api/divisions')
            ->assertOk()
            ->assertJsonPath('data.0.accounts_count', 1)
            ->assertJsonPath('data.1.accounts_count', 0);
    }

    public function test_division_options_and_member_counts_follow_account_and_division_changes(): void
    {
        $this->actingAs($this->manager);
        $this->employee->update(['division_id' => $this->division->id]);

        $sales = $this->postJson('/api/divisions', ['code_division' => 'SLS', 'name' => 'Sales'])->assertCreated()->json('data.id');
        $this->getJson('/api/divisions')
            ->assertJsonFragment(['code_division' => 'SLS', 'accounts_count' => 0])
            ->assertJsonFragment(['code_division' => 'IT', 'accounts_count' => 1]);

        $this->patchJson("/api/accounts/{$this->employee->id}", ['division_id' => $sales])->assertOk();
        $this->getJson('/api/divisions')
            ->assertJsonFragment(['code_division' => 'SLS', 'accounts_count' => 1])
            ->assertJsonFragment(['code_division' => 'IT', 'accounts_count' => 0]);

        $this->patchJson("/api/divisions/{$sales}", ['name' => 'Sales Baru'])->assertOk();
        $this->getJson('/api/accounts')->assertJsonFragment(['name' => 'Sales Baru']);

        $this->deleteJson("/api/divisions/{$sales}")->assertOk();
        $this->assertNull($this->employee->fresh()->division_id);
        $this->getJson('/api/divisions')->assertJsonMissing(['code_division' => 'SLS']);

        $this->deleteJson("/api/accounts/{$this->employee->id}")->assertOk();
        $this->getJson('/api/divisions')->assertJsonFragment(['code_division' => 'IT', 'accounts_count' => 0]);
    }
}
