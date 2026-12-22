<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Option;
use App\Models\Platform;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentCreationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/contents';

    private Division $marketing;

    private Division $creative;

    private Division $ops;

    private Account $picMarketing;

    private Account $picCreative;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->ops = Division::create(['code_division' => 'OPS', 'name' => 'Operasional']);

        $this->picMarketing = $this->makeAccount(Role::EMPLOYEE, $this->marketing, 'pic.mkt');
        $this->picCreative = $this->makeAccount(Role::EMPLOYEE, $this->creative, 'pic.crt');
    }

    private function makeAccount(?string $roleCode, ?Division $division, string $username, bool $active = true): Account
    {
        return Account::create([
            'role_id' => $roleCode !== null ? Role::where('code_role', $roleCode)->value('id') : null,
            'division_id' => $division?->id,
            'fullname' => 'Akun '.$username,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => $active,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function basePayload(array $extra = []): array
    {
        $platformId = Platform::firstOrCreate(['slug' => 'jadiasn'], ['name' => 'JADIASN'])->id;

        return [
            'title' => 'Konten Uji',
            'platform_id' => $platformId,
            'type' => 'Video',
            'marketing_user_id' => $this->picMarketing->id,
            'pic_division_id' => $this->creative->id,
            'pic_account_id' => $this->picCreative->id,
            ...$extra,
        ];
    }

    public function test_authorized_accounts_can_create_content(): void
    {
        $allowed = [
            'admin_no_div' => $this->makeAccount(Role::ADMIN, null, 'adm.nodiv'),
            'admin_ops' => $this->makeAccount(Role::ADMIN, $this->ops, 'adm.ops'),
            'manager_no_div' => $this->makeAccount(Role::MANAGER, null, 'mgr.nodiv'),
            'manager_ops' => $this->makeAccount(Role::MANAGER, $this->ops, 'mgr.ops'),
            'spv_mkt' => $this->makeAccount(Role::SUPERVISOR, $this->marketing, 'spv.mkt'),
            'spv_crt' => $this->makeAccount(Role::SUPERVISOR, $this->creative, 'spv.crt'),
        ];

        foreach ($allowed as $label => $account) {
            $this->actingAs($account)
                ->postJson(self::ENDPOINT, $this->basePayload(['title' => 'Konten '.$label]))
                ->assertCreated()
                ->assertJsonPath('data.production_status', 'creative:1');
        }

        $this->assertSame(count($allowed), Content::count());
    }

    public function test_unauthorized_and_freelance_accounts_receive_403_and_create_no_rows(): void
    {
        $denied = [
            'spv_ops' => $this->makeAccount(Role::SUPERVISOR, $this->ops, 'spv.ops'),
            'emp_mkt' => $this->makeAccount(Role::EMPLOYEE, $this->marketing, 'emp.mkt'),
            'emp_crt' => $this->makeAccount(Role::EMPLOYEE, $this->creative, 'emp.crt'),
            'emp_ops' => $this->makeAccount(Role::EMPLOYEE, $this->ops, 'emp.ops'),
            'spv_no_div' => $this->makeAccount(Role::SUPERVISOR, null, 'spv.nodiv'),
            'emp_no_div' => $this->makeAccount(Role::EMPLOYEE, null, 'emp.nodiv'),
            'frl_mkt' => $this->makeAccount(Role::FREELANCE, $this->marketing, 'frl.mkt'),
            'frl_crt' => $this->makeAccount(Role::FREELANCE, $this->creative, 'frl.crt'),
            'frl_no_div' => $this->makeAccount(Role::FREELANCE, null, 'frl.nodiv'),
            'inactive_admin' => $this->makeAccount(Role::ADMIN, null, 'adm.inactive', false),
            'inactive_spv_mkt' => $this->makeAccount(Role::SUPERVISOR, $this->marketing, 'spv.mkt.inactive', false),
        ];

        foreach ($denied as $label => $account) {
            $this->actingAs($account)
                ->postJson(self::ENDPOINT, $this->basePayload(['title' => 'Ditolak '.$label]))
                ->assertForbidden();
        }

        // Fail-closed when role relation is null (cannot be persisted due to NOT NULL FK, verified via policy + HTTP).
        $nullRoleAccount = new Account([
            'role_id' => null,
            'division_id' => $this->marketing->id,
            'fullname' => 'Tanpa Role',
            'username' => 'null.role.mkt',
            'is_active' => true,
        ]);
        $nullRoleAccount->setRelation('role', null);
        $nullRoleAccount->setRelation('division', $this->marketing);

        $this->actingAs($nullRoleAccount)
            ->postJson(self::ENDPOINT, $this->basePayload(['title' => 'Ditolak null role']))
            ->assertForbidden();

        // Direct policy checks fail closed when an assigned or managing account is inactive.
        $inactivePic = $this->makeAccount(Role::EMPLOYEE, $this->marketing, 'pic.mkt.inactive', false);
        $content = Content::factory()->create([
            'marketing_user_id' => $inactivePic->id,
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creative->id,
        ]);
        $this->assertFalse($inactivePic->can('update', $content));
        $this->assertFalse($denied['inactive_admin']->can('manage', Content::class));
        $this->assertFalse($denied['inactive_spv_mkt']->can('update', $content));

        $this->assertSame(1, Content::count());
    }

    public function test_initial_production_status_must_have_script_semantic(): void
    {
        $actor = $this->makeAccount(Role::SUPERVISOR, $this->marketing, 'spv.mkt.status');

        // Explicit Script succeeds.
        $this->actingAs($actor)
            ->postJson(self::ENDPOINT, $this->basePayload(['production_status' => 'creative:1']))
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:1');

        // Omitted defaults to Script.
        $this->actingAs($actor)
            ->postJson(self::ENDPOINT, $this->basePayload())
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:1');

        $countBefore = Content::count();

        // Every non-Script active status is rejected with 422 and clear message.
        foreach (['creative:2', 'creative:3', 'creative:4', 'creative:5', 'creative:6', 'creative:7'] as $statusId) {
            $this->actingAs($actor)
                ->postJson(self::ENDPOINT, $this->basePayload(['production_status' => $statusId]))
                ->assertUnprocessable()
                ->assertJsonPath('errors.production_status.0', 'Status Produksi awal konten baru harus Script.');
        }

        $this->assertSame($countBefore, Content::count());
    }

    public function test_initial_script_status_check_relies_on_semantic_not_hardcoded_id_or_label(): void
    {
        $actor = $this->makeAccount(Role::SUPERVISOR, $this->marketing, 'spv.mkt.semantic');

        Option::where('id', 'creative:1')->update(['archived' => true]);
        Option::where('id', 'creative:2')->update(['semantic' => 'Script', 'label' => 'Naskah Awal']);

        $this->actingAs($actor)
            ->postJson(self::ENDPOINT, $this->basePayload())
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:2');

        $this->actingAs($actor)
            ->postJson(self::ENDPOINT, $this->basePayload(['production_status' => 'creative:2']))
            ->assertCreated()
            ->assertJsonPath('data.production_status', 'creative:2');

        $this->actingAs($actor)
            ->postJson(self::ENDPOINT, $this->basePayload(['production_status' => 'creative:3']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.production_status.0', 'Status Produksi awal konten baru harus Script.');
    }

    public function test_status_transitions_remain_unlocked_and_worksheet_reads_unchanged(): void
    {
        $supervisor = $this->makeAccount(Role::SUPERVISOR, $this->marketing, 'spv.mkt.flow');
        $marketing = $this->makeAccount(Role::EMPLOYEE, $this->marketing, 'emp.mkt.flow');
        $ops = $this->makeAccount(Role::EMPLOYEE, $this->ops, 'emp.ops.read');
        $freelance = $this->makeAccount(Role::FREELANCE, $this->marketing, 'frl.mkt.read');

        $id = $this->actingAs($supervisor)
            ->postJson(self::ENDPOINT, $this->basePayload(['title' => 'Alur Bebas', 'marketing_user_id' => $marketing->id]))
            ->assertCreated()
            ->json('data.id');

        // Status transitions are not locked to a fixed sequence.
        $this->actingAs($marketing)
            ->patchJson(self::ENDPOINT."/{$id}/production-status", ['production_status' => 'creative:4'])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:4');

        $this->actingAs($marketing)
            ->patchJson(self::ENDPOINT."/{$id}/production-status", ['production_status' => 'creative:2'])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:2');

        $this->actingAs($marketing)
            ->patchJson(self::ENDPOINT."/{$id}/production-status", ['production_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:6');

        // Read access for OPS and Freelance remains unchanged.
        $this->actingAs($ops)->getJson(self::ENDPOINT)->assertOk();
        $this->actingAs($freelance)->getJson(self::ENDPOINT)->assertOk();
    }
}
