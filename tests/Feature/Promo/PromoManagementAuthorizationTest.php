<?php

namespace Tests\Feature\Promo;

use App\Models\Account;
use App\Models\Funnel;
use App\Models\Platform;
use App\Models\PromoCode;
use App\Models\PromoSource;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PromoManagementAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Platform $platform;

    private Funnel $funnel;

    private PromoSource $source;

    private PromoCode $promoCode;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->platform = Platform::factory()->create(['slug' => 'app-promo', 'name' => 'App Promo']);
        $this->funnel = Funnel::create(['name' => 'Funnel Awal']);
        $this->source = PromoSource::create(['name' => 'Source Awal']);
        $this->promoCode = PromoCode::create([
            'platform_id' => $this->platform->id,
            'code' => 'AWAL10',
            'funnel_id' => $this->funnel->id,
            'source_id' => $this->source->id,
        ]);
    }

    public function test_freelance_gets_403_on_all_promo_write_endpoints_and_db_stays_unchanged(): void
    {
        $freelance = $this->account(Role::FREELANCE);
        $this->actingAs($freelance);

        $forbidden = ['message' => 'Anda tidak memiliki akses untuk melakukan aksi ini.'];

        // Promo codes: create, bulk, update (PUT & PATCH), delete
        $this->postJson('/api/promo-codes', [
            'code' => 'FRLNEW',
            'platform_id' => $this->platform->id,
            'funnel_id' => $this->funnel->id,
            'source_id' => $this->source->id,
        ])->assertForbidden()->assertExactJson($forbidden);

        $this->postJson('/api/promo-codes/bulk', [
            'rows' => [[
                'code' => 'FRLBULK',
                'platform_id' => $this->platform->id,
                'funnel_id' => $this->funnel->id,
                'source_id' => $this->source->id,
            ]],
        ])->assertForbidden()->assertExactJson($forbidden);

        $this->putJson("/api/promo-codes/{$this->promoCode->id}", ['code' => 'UBAHPUT'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->patchJson("/api/promo-codes/{$this->promoCode->id}", ['code' => 'UBAHPATCH'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->deleteJson("/api/promo-codes/{$this->promoCode->id}")
            ->assertForbidden()->assertExactJson($forbidden);

        // Funnels: create, update (PUT & PATCH), delete
        $this->postJson('/api/funnels', ['name' => 'Funnel FRL'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->putJson("/api/funnels/{$this->funnel->id}", ['name' => 'Funnel Put'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->patchJson("/api/funnels/{$this->funnel->id}", ['name' => 'Funnel Patch'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->deleteJson("/api/funnels/{$this->funnel->id}")
            ->assertForbidden()->assertExactJson($forbidden);

        // Promo sources: create, update (PUT & PATCH), delete
        $this->postJson('/api/promo-sources', ['name' => 'Source FRL'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->putJson("/api/promo-sources/{$this->source->id}", ['name' => 'Source Put'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->patchJson("/api/promo-sources/{$this->source->id}", ['name' => 'Source Patch'])
            ->assertForbidden()->assertExactJson($forbidden);
        $this->deleteJson("/api/promo-sources/{$this->source->id}")
            ->assertForbidden()->assertExactJson($forbidden);

        // Verify DB is completely unchanged
        $this->assertDatabaseMissing('promo_codes', ['code' => 'FRLNEW']);
        $this->assertDatabaseMissing('promo_codes', ['code' => 'FRLBULK']);
        $this->assertDatabaseHas('promo_codes', ['id' => $this->promoCode->id, 'code' => 'AWAL10']);
        $this->assertDatabaseMissing('funnels', ['name' => 'Funnel FRL']);
        $this->assertDatabaseHas('funnels', ['id' => $this->funnel->id, 'name' => 'Funnel Awal']);
        $this->assertDatabaseMissing('promo_sources', ['name' => 'Source FRL']);
        $this->assertDatabaseHas('promo_sources', ['id' => $this->source->id, 'name' => 'Source Awal']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function allowedManagerRoles(): array
    {
        return [
            'Admin' => [Role::ADMIN],
            'Manager' => [Role::MANAGER],
            'Supervisor' => [Role::SUPERVISOR],
            'Employee' => [Role::EMPLOYEE],
        ];
    }

    #[DataProvider('allowedManagerRoles')]
    public function test_allowed_roles_can_manage_promo_codes_bulk_funnels_and_sources(string $roleCode): void
    {
        $actor = $this->account($roleCode);
        $this->actingAs($actor);

        // Promo code create, update, delete
        $createdCode = $this->postJson('/api/promo-codes', [
            'code' => "CODE{$roleCode}",
            'platform_id' => $this->platform->id,
            'funnel_id' => $this->funnel->id,
            'source_id' => $this->source->id,
        ])->assertCreated();
        $codeId = $createdCode->json('data.id');

        $this->patchJson("/api/promo-codes/{$codeId}", ['code' => "CODE{$roleCode}V2"])->assertOk();
        $this->deleteJson("/api/promo-codes/{$codeId}")->assertOk();

        // Bulk promo code
        $this->postJson('/api/promo-codes/bulk', [
            'rows' => [[
                'code' => "BULK{$roleCode}",
                'platform_id' => $this->platform->id,
                'funnel_id' => $this->funnel->id,
                'source_id' => $this->source->id,
            ]],
        ])->assertOk()->assertJsonPath('data.summary.succeeded', 1);

        // Funnel create, update, delete
        $funnelId = $this->postJson('/api/funnels', ['name' => "Funnel {$roleCode}"])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/funnels/{$funnelId}", ['name' => "Funnel {$roleCode} Rev"])->assertOk();
        $this->deleteJson("/api/funnels/{$funnelId}")->assertOk();

        // Source create, update, delete
        $sourceId = $this->postJson('/api/promo-sources', ['name' => "Source {$roleCode}"])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/promo-sources/{$sourceId}", ['name' => "Source {$roleCode} Rev"])->assertOk();
        $this->deleteJson("/api/promo-sources/{$sourceId}")->assertOk();
    }

    public function test_freelance_keeps_read_access_to_all_promo_get_endpoints_and_export(): void
    {
        $freelance = $this->account(Role::FREELANCE);
        $this->actingAs($freelance);

        $range = 'date_from=2026-11-01&date_to=2026-11-30';

        $this->getJson('/api/promo-codes')->assertOk();
        $this->getJson("/api/promo-codes/{$this->promoCode->id}")->assertOk();
        $this->getJson('/api/promo-codes/unregistered')->assertOk();
        $this->getJson('/api/funnels')->assertOk();
        $this->getJson("/api/funnels/{$this->funnel->id}")->assertOk();
        $this->getJson('/api/promo-sources')->assertOk();
        $this->getJson("/api/promo-sources/{$this->source->id}")->assertOk();

        $this->getJson('/api/promo-analysis/filters')->assertOk();
        $this->getJson("/api/promo-analysis/summary?{$range}")->assertOk();
        $this->getJson("/api/promo-analysis/product-types?{$range}")->assertOk();
        $this->getJson("/api/promo-analysis/funnels?{$range}")->assertOk();
        $this->getJson("/api/promo-analysis/sources?{$range}")->assertOk();
        $this->getJson("/api/promo-analysis/codes?{$range}")->assertOk();
        $this->getJson("/api/promo-analysis/codes/usages?{$range}&code=AWAL10&platform_id={$this->platform->id}")->assertOk();
        $this->getJson("/api/promo-analysis/trend?{$range}")->assertOk();
        $this->getJson("/api/promo-analysis/top-codes?{$range}")->assertOk();
        $this->get("/api/promo-analysis/export?{$range}")->assertOk();
    }

    public function test_account_with_null_role_is_denied_fail_closed(): void
    {
        $account = $this->account(Role::EMPLOYEE);
        $account->setRelation('role', null);

        $this->assertFalse($account->canManagePromo());
        $this->assertFalse($account->can('create', PromoCode::class));
        $this->assertFalse($account->can('update', $this->promoCode));
        $this->assertFalse($account->can('delete', $this->promoCode));
        $this->assertFalse($account->can('create', Funnel::class));
        $this->assertFalse($account->can('create', PromoSource::class));
    }

    private function account(string $roleCode): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $roleCode)->value('id'),
            'fullname' => "Akun {$roleCode}",
            'username' => 'promo.'.strtolower($roleCode).'.'.uniqid(),
            'password' => 'Secret123!',
        ]);
    }
}
