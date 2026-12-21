<?php

namespace Tests\Feature\Account;

use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Task;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountCrudTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Account $employee;

    private Role $employeeRole;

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
        $this->employeeRole = Role::where('code_role', Role::EMPLOYEE)->first();
        $this->employee = Account::create([
            'role_id' => $this->employeeRole->id,
            'fullname' => 'Existing Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'fullname' => 'New Employee',
            'username' => 'new.employee',
            'password' => 'Secret123!',
            'role_id' => $this->employeeRole->id,
            'division_id' => null,
        ], $overrides);
    }

    public function test_account_page_renders_shared_forms_for_manager_and_read_only_list_for_staff(): void
    {
        $this->actingAs($this->manager)->get('/settings?tab=accounts')
            ->assertOk()
            ->assertSee('id="create-fullname"', false)
            ->assertSee('id="edit-fullname"', false)
            ->assertSee('aria-describedby="edit-username-help edit-username-error"', false)
            ->assertSee(":type=\"showDraftPassword ? 'text' : 'password'\"", false)
            ->assertSee(":type=\"showPassword ? 'text' : 'password'\"", false)
            ->assertSee('Akun yang memiliki riwayat tugas tidak dapat dihapus.')
            ->assertSee('aria-describedby="delete-user-identity delete-user-desc delete-user-history"', false)
            ->assertSee('id="delete-user-identity"', false)
            ->assertSee('Penghapusan tidak dapat dibatalkan.')
            ->assertSee('Identitas akun')
            ->assertSee('Role dan divisi')
            ->assertSee('Keamanan akun')
            ->assertSee('Buang perubahan?')
            ->assertSee('Rincian berdasarkan role')
            ->assertSee('Anda tidak dapat menghapus akun sendiri.');

        $this->actingAs($this->employee)->get('/settings?tab=accounts')
            ->assertOk()
            ->assertDontSee('id="create-fullname"', false)
            ->assertDontSee('id="edit-fullname"', false)
            ->assertSee('Ringkasan Akun');
    }

    public function test_guest_cannot_access_account_endpoints(): void
    {
        $this->getJson('/api/accounts')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Silakan login terlebih dahulu.']);
        $this->postJson('/api/accounts', $this->validPayload())->assertUnauthorized();
        $this->putJson("/api/accounts/{$this->employee->id}", ['fullname' => 'X'])->assertUnauthorized();
        $this->deleteJson("/api/accounts/{$this->employee->id}")->assertUnauthorized();
    }

    public function test_employee_can_list_accounts(): void
    {
        $this->actingAs($this->employee)
            ->getJson('/api/accounts')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.username', 'admin')
            ->assertJsonPath('data.1.username', 'manager')
            ->assertJsonPath('data.2.username', 'employee');
    }

    public function test_employee_cannot_create_update_or_delete_accounts(): void
    {
        $this->actingAs($this->employee);
        $forbidden = ['message' => 'Anda tidak memiliki akses untuk melakukan aksi ini.'];

        $this->postJson('/api/accounts', $this->validPayload())->assertForbidden()->assertExactJson($forbidden);
        $this->putJson("/api/accounts/{$this->manager->id}", ['fullname' => 'X'])->assertForbidden()->assertExactJson($forbidden);
        $this->patchJson("/api/accounts/{$this->manager->id}", ['fullname' => 'X'])->assertForbidden()->assertExactJson($forbidden);
        $this->patchJson("/api/accounts/{$this->employee->id}", ['fullname' => 'X'])->assertForbidden();
        $this->deleteJson("/api/accounts/{$this->manager->id}")->assertForbidden()->assertExactJson($forbidden);

        $this->assertDatabaseCount('accounts', 3);
        $this->assertDatabaseHas('accounts', ['id' => $this->manager->id, 'fullname' => $this->manager->fullname]);
    }

    public function test_manager_can_list_all_accounts(): void
    {
        $this->actingAs($this->manager)
            ->getJson('/api/accounts')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.username', 'admin')
            ->assertJsonPath('data.0.role.code_role', Role::ADMIN)
            ->assertJsonPath('data.1.username', 'manager')
            ->assertJsonPath('data.1.role.code_role', Role::MANAGER)
            ->assertJsonPath('data.2.username', 'employee')
            ->assertJsonMissingPath('data.0.password');
    }

    public function test_account_list_and_update_report_active_status(): void
    {
        $this->employee->update(['is_active' => false]);

        $this->actingAs($this->manager)
            ->getJson('/api/accounts')
            ->assertOk()
            ->assertJsonPath('data.0.is_active', true)
            ->assertJsonPath('data.1.is_active', true)
            ->assertJsonPath('data.2.is_active', false);

        $this->patchJson("/api/accounts/{$this->employee->id}", ['fullname' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_manager_can_register_new_account(): void
    {
        $division = Division::create(['code_division' => 'IT', 'name' => 'Information Tech']);

        $this->actingAs($this->manager)
            ->postJson('/api/accounts', $this->validPayload(['division_id' => $division->id]))
            ->assertCreated()
            ->assertJson([
                'message' => 'Akun berhasil dibuat.',
                'data' => [
                    'fullname' => 'New Employee',
                    'username' => 'new.employee',
                    'role' => ['code_role' => Role::EMPLOYEE],
                    'division' => ['code_division' => 'IT'],
                ],
            ])
            ->assertJsonMissingPath('data.password');

        $account = Account::where('username', 'new.employee')->first();
        $this->assertTrue(Hash::check('Secret123!', $account->password));
    }

    public function test_registered_account_can_login(): void
    {
        $this->actingAs($this->manager)->postJson('/api/accounts', $this->validPayload());
        $this->app['auth']->guard('web')->logout();

        $this->postJson('/api/login', ['username' => 'new.employee', 'password' => 'Secret123!'])
            ->assertOk()
            ->assertJsonPath('data.username', 'new.employee');
    }

    public function test_register_validates_input(): void
    {
        $this->actingAs($this->manager);

        $this->postJson('/api/accounts', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fullname', 'username', 'password', 'role_id']);

        $this->postJson('/api/accounts', $this->validPayload(['username' => 'employee']))
            ->assertJsonValidationErrors(['username' => 'Username sudah digunakan.']);

        $this->postJson('/api/accounts', $this->validPayload(['username' => 'a b']))
            ->assertJsonValidationErrors('username');

        $this->postJson('/api/accounts', $this->validPayload(['password' => 'short']))
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/accounts', $this->validPayload(['password' => '12345678']))
            ->assertJsonValidationErrors(['password' => [
                'Password harus berisi huruf besar dan huruf kecil.',
                'Password harus berisi minimal satu simbol.',
            ]]);

        $this->postJson('/api/accounts', $this->validPayload(['password' => 'Secret1234']))
            ->assertJsonValidationErrors(['password' => 'Password harus berisi minimal satu simbol.']);

        $this->postJson('/api/accounts', $this->validPayload(['role_id' => 999, 'division_id' => 999]))
            ->assertJsonValidationErrors(['role_id', 'division_id']);

        $this->assertDatabaseCount('accounts', 3);
    }

    public function test_weak_password_is_rejected_on_update(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("/api/accounts/{$this->employee->id}", ['password' => 'password'])
            ->assertJsonValidationErrors('password');
    }

    public function test_session_of_a_deactivated_manager_ends_on_the_next_request(): void
    {
        $this->actingAs($this->manager);
        $this->manager->forceFill(['is_active' => false])->save();

        $this->postJson('/api/accounts', $this->validPayload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Akun Anda nonaktif. Hubungi Admin.');

        $this->assertGuest();
        $this->assertDatabaseMissing('accounts', ['username' => 'new.employee']);
    }

    public function test_deactivating_an_account_ends_its_sessions_on_every_device(): void
    {
        config(['session.driver' => 'database']);
        $laptop = $this->logInAsEmployee();
        $phone = $this->logInAsEmployee();
        $this->assertSame(2, DB::table('sessions')->where('user_id', $this->employee->id)->count());

        $this->withCookie(config('session.cookie'), $phone)->getJson('/api/tasks/meta')->assertOk();

        $this->employee->update(['is_active' => false]);
        $this->employee->update(['is_active' => true]);

        $this->assertDatabaseMissing('sessions', ['user_id' => $this->employee->id]);

        foreach ([$laptop, $phone] as $session) {
            $this->newDevice();
            $this->withCookie(config('session.cookie'), $session)->getJson('/api/tasks/meta')->assertUnauthorized();
            $this->newDevice();
            $this->withCookie(config('session.cookie'), $session)->get('/dashboard')->assertRedirect(route('login'));
        }
    }

    public function test_changing_another_accounts_password_closes_all_of_its_sessions(): void
    {
        config(['session.driver' => 'database']);
        $laptop = $this->logInAsEmployee();
        $phone = $this->logInAsEmployee();
        $managerSession = $this->logInAs('manager', 'Manager123!');

        $this->asDevice($managerSession)
            ->patchJson("/api/accounts/{$this->employee->id}", ['password' => 'NewSecret123!'])
            ->assertOk();

        $this->assertDatabaseMissing('sessions', ['user_id' => $this->employee->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $this->manager->id]);

        foreach ([$laptop, $phone] as $session) {
            $this->asDevice($session)->getJson('/api/tasks/meta')->assertUnauthorized();
            $this->asDevice($session)->get('/dashboard')->assertRedirect(route('login'));
        }

        $this->asDevice($managerSession)->getJson('/api/tasks/meta')->assertOk();
    }

    public function test_changing_another_accounts_role_closes_all_of_its_sessions(): void
    {
        config(['session.driver' => 'database']);
        $laptop = $this->logInAsEmployee();
        $phone = $this->logInAsEmployee();
        $managerSession = $this->logInAs('manager', 'Manager123!');
        $supervisorRoleId = Role::where('code_role', Role::SUPERVISOR)->value('id');

        $this->asDevice($managerSession)
            ->patchJson("/api/accounts/{$this->employee->id}", ['role_id' => $supervisorRoleId])
            ->assertOk();

        $this->assertDatabaseMissing('sessions', ['user_id' => $this->employee->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $this->manager->id]);

        foreach ([$laptop, $phone] as $session) {
            $this->asDevice($session)->getJson('/api/tasks/meta')->assertUnauthorized();
        }
    }

    public function test_changing_own_password_keeps_current_session_and_closes_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $laptop = $this->logInAs('manager', 'Manager123!');
        $phone = $this->logInAs('manager', 'Manager123!');
        $employeeSession = $this->logInAsEmployee();

        $this->asDevice($laptop)
            ->patchJson("/api/accounts/{$this->manager->id}", ['password' => 'ManagerNew123!'])
            ->assertOk();

        $this->assertSame(1, DB::table('sessions')->where('user_id', $this->manager->id)->count());
        $this->assertDatabaseHas('sessions', ['user_id' => $this->employee->id]);

        $this->asDevice($laptop)->getJson('/api/tasks/meta')->assertOk();

        $this->asDevice($phone)->getJson('/api/tasks/meta')->assertUnauthorized();
        $this->asDevice($phone)->get('/dashboard')->assertRedirect(route('login'));

        $this->asDevice($employeeSession)->getJson('/api/tasks/meta')->assertOk();
    }

    public function test_updating_non_security_fields_or_unchanged_password_and_role_keeps_sessions_alive(): void
    {
        config(['session.driver' => 'database']);
        $laptop = $this->logInAsEmployee();
        $phone = $this->logInAsEmployee();
        $managerSession = $this->logInAs('manager', 'Manager123!');

        $this->asDevice($managerSession)
            ->patchJson("/api/accounts/{$this->employee->id}", [
                'fullname' => 'Renamed Employee',
                'role_id' => $this->employeeRole->id,
                'password' => 'Employee123!',
            ])
            ->assertOk();

        $this->assertSame(2, DB::table('sessions')->where('user_id', $this->employee->id)->count());

        foreach ([$laptop, $phone] as $session) {
            $this->asDevice($session)->getJson('/api/tasks/meta')->assertOk();
        }
    }

    public function test_rejected_updates_do_not_close_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = Account::where('username', 'admin')->firstOrFail();
        $adminSession = $this->logInAs('admin', 'Uji-Admin-1');
        $managerSession = $this->logInAs('manager', 'Manager123!');
        $managerOtherSession = $this->logInAs('manager', 'Manager123!');

        // 403: Manager tries to change Admin password
        $this->asDevice($managerSession)
            ->patchJson("/api/accounts/{$admin->id}", ['password' => 'Hijack123!'])
            ->assertForbidden();

        // 422: Manager tries to change own role
        $this->asDevice($managerSession)
            ->patchJson("/api/accounts/{$this->manager->id}", ['role_id' => $this->employeeRole->id])
            ->assertUnprocessable();

        $this->assertSame(1, DB::table('sessions')->where('user_id', $admin->id)->count());
        $this->assertSame(2, DB::table('sessions')->where('user_id', $this->manager->id)->count());

        $this->asDevice($adminSession)->getJson('/api/tasks/meta')->assertOk();
        $this->asDevice($managerOtherSession)->getJson('/api/tasks/meta')->assertOk();
    }

    private function asDevice(string $sessionCookie): static
    {
        $this->newDevice();

        return $this->withCredentials()->withCookie(config('session.cookie'), $sessionCookie);
    }

    private function logInAsEmployee(): string
    {
        return $this->logInAs('employee', 'Employee123!');
    }

    private function logInAs(string $username, string $password): string
    {
        $this->newDevice();

        return $this->postJson('/api/login', ['username' => $username, 'password' => $password])
            ->assertOk()
            ->getCookie(config('session.cookie'))
            ->getValue();
    }

    /**
     * Tests share one app, so drop the user and session data the previous request left in memory.
     */
    private function newDevice(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
    }

    public function test_manager_can_update_account_by_id(): void
    {
        $division = Division::create(['code_division' => 'HR', 'name' => 'Human Resource']);

        $this->actingAs($this->manager)
            ->putJson("/api/accounts/{$this->employee->id}", [
                'fullname' => 'Updated Employee',
                'division_id' => $division->id,
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'Akun berhasil diperbarui.',
                'data' => [
                    'id' => $this->employee->id,
                    'fullname' => 'Updated Employee',
                    'username' => 'employee',
                    'division' => ['code_division' => 'HR'],
                ],
            ]);

        $this->assertTrue(Hash::check('Employee123!', $this->employee->fresh()->password));
    }

    public function test_manager_can_change_account_password(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("/api/accounts/{$this->employee->id}", ['password' => 'NewSecret123!'])
            ->assertOk();

        $this->assertTrue(Hash::check('NewSecret123!', $this->employee->fresh()->password));
    }

    public function test_update_keeps_own_username_but_rejects_taken_username(): void
    {
        $this->actingAs($this->manager);

        $this->putJson("/api/accounts/{$this->employee->id}", ['username' => 'employee'])
            ->assertOk();

        $this->putJson("/api/accounts/{$this->employee->id}", ['username' => 'admin'])
            ->assertJsonValidationErrors(['username' => 'Username sudah digunakan.']);
    }

    public function test_update_unknown_account_returns_not_found(): void
    {
        $this->actingAs($this->manager)
            ->putJson('/api/accounts/999', ['fullname' => 'Nobody'])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Data tidak ditemukan.']);
    }

    public function test_manager_can_delete_account_by_id(): void
    {
        $this->actingAs($this->manager)
            ->deleteJson("/api/accounts/{$this->employee->id}")
            ->assertOk()
            ->assertJson(['message' => 'Akun berhasil dihapus.']);

        $this->assertDatabaseMissing('accounts', ['id' => $this->employee->id]);
    }

    public function test_delete_unknown_account_returns_not_found(): void
    {
        $this->actingAs($this->manager)
            ->deleteJson('/api/accounts/999')
            ->assertNotFound();
    }

    public function test_manager_cannot_change_own_role(): void
    {
        $this->actingAs($this->manager)
            ->putJson("/api/accounts/{$this->manager->id}", ['role_id' => $this->employeeRole->id])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Anda tidak dapat mengubah role akun Anda sendiri.']);

        $this->assertTrue($this->manager->fresh()->isManager());
    }

    public function test_manager_can_update_own_profile_when_role_is_unchanged(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("/api/accounts/{$this->manager->id}", [
                'fullname' => 'Manager Baru',
                'role_id' => $this->manager->role_id,
            ])
            ->assertOk()
            ->assertJsonPath('data.fullname', 'Manager Baru');

        $this->assertTrue($this->manager->fresh()->isManager());
    }

    public function test_manager_can_change_role_of_another_account(): void
    {
        $this->actingAs($this->manager)
            ->patchJson("/api/accounts/{$this->employee->id}", ['role_id' => $this->manager->role_id])
            ->assertOk()
            ->assertJsonPath('data.role.code_role', Role::MANAGER);

        $this->assertTrue($this->employee->fresh()->isManager());
    }

    public function test_manager_cannot_delete_own_account(): void
    {
        $this->actingAs($this->manager)
            ->deleteJson("/api/accounts/{$this->manager->id}")
            ->assertUnprocessable()
            ->assertJson(['message' => 'Anda tidak dapat menghapus akun Anda sendiri.']);

        $this->assertDatabaseHas('accounts', ['id' => $this->manager->id]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function createKontenReferenceProvider(): array
    {
        return [
            'contents.marketing_user_id' => ['contents.marketing_user_id'],
            'contents.pic_account_id' => ['contents.pic_account_id'],
            'contents.published_by' => ['contents.published_by'],
            'events.user_id' => ['events.user_id'],
            'footage.uploaded_by' => ['footage.uploaded_by'],
            'kpis.user_id' => ['kpis.user_id'],
            'user_apps.user_id' => ['user_apps.user_id'],
        ];
    }

    #[DataProvider('createKontenReferenceProvider')]
    public function test_manager_cannot_delete_account_referenced_by_create_konten_data(string $reference): void
    {
        $this->seedCreateKontenReference($reference, $this->employee->id);

        $this->actingAs($this->manager)
            ->deleteJson("/api/accounts/{$this->employee->id}")
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Akun ini masih direferensikan oleh data Create Konten dan tidak dapat dihapus. Nonaktifkan akun ini sebagai gantinya.',
            ]);

        $this->assertDatabaseHas('accounts', ['id' => $this->employee->id]);
    }

    public function test_manager_can_delete_account_without_create_konten_references(): void
    {
        $referencedAccount = Account::create([
            'role_id' => $this->employeeRole->id,
            'fullname' => 'Referenced Employee',
            'username' => 'referenced.employee',
            'password' => 'Employee123!',
        ]);

        $this->seedCreateKontenReference('contents.pic_account_id', $referencedAccount->id);
        $this->seedCreateKontenReference('kpis.user_id', $referencedAccount->id);

        $this->actingAs($this->manager)
            ->deleteJson("/api/accounts/{$this->employee->id}")
            ->assertOk()
            ->assertJson(['message' => 'Akun berhasil dihapus.']);

        $this->assertDatabaseMissing('accounts', ['id' => $this->employee->id]);
        $this->assertDatabaseHas('contents', ['pic_account_id' => $referencedAccount->id]);
        $this->assertDatabaseHas('kpis', ['user_id' => $referencedAccount->id]);
    }

    public function test_task_history_takes_precedence_over_create_konten_references(): void
    {
        $division = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        Task::factory()->withPics($this->employee)->create([
            'division_id' => $division->id,
            'creator_id' => $this->manager->id,
        ]);
        $this->seedCreateKontenReference('contents.pic_account_id', $this->employee->id);

        $this->actingAs($this->manager)
            ->deleteJson("/api/accounts/{$this->employee->id}")
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Akun ini memiliki riwayat tugas dan tidak dapat dihapus. Nonaktifkan akun ini sebagai gantinya.',
            ]);

        $this->assertDatabaseHas('accounts', ['id' => $this->employee->id]);
    }

    private function seedCreateKontenReference(string $reference, int $accountId): void
    {
        $platformId = Platform::firstOrCreate(['slug' => 'jadiasn'], ['name' => 'JADIASN'])->id;

        $baseContent = [
            'title' => 'Konten Uji',
            'platform_id' => $platformId,
            'type' => 'Video',
            'created_date' => '2026-11-30',
            'production_status' => 'creative:1',
            // PIC is required; the manager never blocks deleting the employee under test.
            'pic_account_id' => $this->manager->id,
            'pic_division_id' => Division::firstOrCreate(['code_division' => Division::CODE_CREATIVE], ['name' => 'Creative'])->id,
        ];

        match ($reference) {
            'contents.marketing_user_id' => DB::table('contents')->insert(array_merge($baseContent, [
                'marketing_user_id' => $accountId,
            ])),
            'contents.pic_account_id' => DB::table('contents')->insert(array_merge($baseContent, [
                'pic_account_id' => $accountId,
            ])),
            'contents.published_by' => DB::table('contents')->insert(array_merge($baseContent, [
                'published_by' => $accountId,
            ])),
            'events.user_id' => DB::table('events')->insert([
                'content_id' => DB::table('contents')->insertGetId($baseContent),
                'user_id' => $accountId,
                'field' => 'production_status',
                'at' => '2026-11-30 09:00:00',
            ]),
            'footage.uploaded_by' => DB::table('footage')->insert([
                'platform_id' => $platformId,
                'type' => 'Video',
                'kind' => 'link',
                'title' => 'Footage Uji',
                'url' => 'https://example.com/footage',
                'uploaded_by' => $accountId,
            ]),
            'kpis.user_id' => DB::table('kpis')->insert([
                'user_id' => $accountId,
                'kpi_type' => 'marketing',
                'platform_id' => $platformId,
                'type' => 'Video',
                'work_date' => '2026-11-30',
                'upload_date' => '2026-12-01',
                'amount' => 3,
            ]),
            'user_apps.user_id' => DB::table('user_apps')->insert([
                'user_id' => $accountId,
                'platform_id' => $platformId,
            ]),
        };
    }
}
