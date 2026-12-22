<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\PlatformSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies against real MySQL (whose default collation is case-insensitive) that every Creative Desk
 * option ID validator enforces exact byte-for-byte matches and rejects case variants and display labels.
 */
class OptionIdCaseSensitivityMysqlTest extends TestCase
{
    use RefreshDatabase;

    private Division $creativeDivision;

    private Division $marketingDivision;

    private Account $supervisorMarketing;

    private Account $staffCreative;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL: menguji validasi ID opsi case-sensitive terhadap collation case-insensitive MySQL.');
        }

        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
            PlatformSeeder::class,
        ]);

        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $supervisorRoleId = (int) Role::where('code_role', Role::SUPERVISOR)->value('id');
        $employeeRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->supervisorMarketing = Account::create([
            'role_id' => $supervisorRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'SPV Marketing MySQL',
            'username' => 'spv.mkt.mysql',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->staffCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Staff Creative MySQL',
            'username' => 'staff.crt.mysql',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_dashboard_and_worksheet_filters_accept_exact_option_ids_and_reject_case_variants_on_mysql(): void
    {
        $this->actingAs($this->supervisorMarketing);

        $filterEndpoints = [
            '/api/creative-desk/dashboard/kpi',
            '/api/creative-desk/dashboard/deadlines',
            '/api/creative-desk/dashboard/production-queue',
            '/api/creative-desk/dashboard/pic-contributions',
            '/api/creative-desk/contents',
            '/api/creative-desk/contents/summary',
        ];

        $jadiasnId = (int) Platform::where('slug', 'jadiasn')->value('id');

        foreach ($filterEndpoints as $endpoint) {
            $this->getJson($endpoint.'?month=2026-12&platform_ids[]='.$jadiasnId.'&statuses[]=creative:7')->assertOk();

            foreach (['APP:1', 'JadiASN', 999999] as $badPlatform) {
                $this->getJson($endpoint.'?month=2026-12&platform_ids[]='.urlencode((string) $badPlatform))
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors(['platform_ids.0']);
            }

            foreach (['CREATIVE:7', 'Creative:7', 'Posted'] as $badStatus) {
                $this->getJson($endpoint.'?month=2026-12&statuses[]='.urlencode($badStatus))
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors(['statuses.0' => 'Status Produksi tidak ditemukan.']);
            }
        }
    }

    public function test_targets_accept_exact_app_id_and_reject_case_variants_and_labels_on_mysql(): void
    {
        $this->actingAs($this->supervisorMarketing);

        $jadiasnId = (int) Platform::where('slug', 'jadiasn')->value('id');

        $this->putJson('/api/creative-desk/targets/shared', [
            'platform_id' => $jadiasnId,
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => 10,
            'divisions' => [],
        ])->assertOk();

        $marketingStaff = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Staff Marketing MySQL',
            'username' => 'staff.mkt.mysql',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->putJson('/api/creative-desk/targets/individual', [
            'account_id' => $marketingStaff->id,
            'kpi_type' => 'marketing',
            'platform_id' => $jadiasnId,
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'amount' => 5,
        ])->assertOk();

        foreach (['app:1', 'JadiASN', 999999] as $badPlatform) {
            $this->putJson('/api/creative-desk/targets/shared', [
                'platform_id' => $badPlatform,
                'type' => 'Video',
                'date' => '2026-12-10',
                'amount' => 10,
                'divisions' => [],
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['platform_id']);

            $this->putJson('/api/creative-desk/targets/individual', [
                'account_id' => $marketingStaff->id,
                'kpi_type' => 'marketing',
                'platform_id' => $badPlatform,
                'type' => 'Video',
                'work_date' => '2026-12-10',
                'amount' => 5,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['platform_id']);
        }
    }

    public function test_worksheet_and_workflow_accept_exact_option_ids_and_reject_case_variants_and_labels_on_mysql(): void
    {
        $this->actingAs($this->supervisorMarketing);

        $platformId = Platform::firstOrCreate(['slug' => 'jadiasn'], ['name' => 'JADIASN'])->id;

        $base = [
            'title' => 'Konten Case MySQL',
            'platform_id' => $platformId,
            'type' => 'Video',
            'marketing_user_id' => $this->supervisorMarketing->id,
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->staffCreative->id,
            'priority' => 'priority:1',
            'talent_status' => 'talent:1',
            'production_status' => 'creative:1',
        ];

        $contentId = $this->postJson('/api/creative-desk/contents', $base)
            ->assertCreated()
            ->json('data.id');

        // Store rejects case variants and display labels for option fields.
        foreach ([
            ['priority', 'PRIORITY:1'],
            ['talent_status', 'TALENT:1'],
            ['production_status', 'CREATIVE:1'],
            ['production_status', 'Script'],
        ] as [$field, $badValue]) {
            $this->postJson('/api/creative-desk/contents', [...$base, $field => $badValue])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$field]);
        }

        // Update Worksheet accepts exact IDs and rejects case variants.
        $this->patchJson("/api/creative-desk/contents/{$contentId}", ['platform_id' => $platformId, 'priority' => 'priority:1'])
            ->assertOk();
        $this->patchJson("/api/creative-desk/contents/{$contentId}", ['priority' => 'PRIORITY:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority']);

        // Workflow endpoints accept exact IDs and reject case variants and labels.
        $this->patchJson("/api/creative-desk/contents/{$contentId}/talent", ['talent_name' => 'TALENTNAME:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_name']);
        $this->patchJson("/api/creative-desk/contents/{$contentId}/talent", ['talent_name' => 'talentName:1'])
            ->assertOk();

        $this->patchJson("/api/creative-desk/contents/{$contentId}/talent-status", ['talent_status' => 'TALENT:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);
        $this->patchJson("/api/creative-desk/contents/{$contentId}/talent-status", ['talent_status' => 'talent:1'])
            ->assertOk();

        foreach (['CREATIVE:7', 'Creative:7', 'Posted'] as $badStatus) {
            $this->patchJson("/api/creative-desk/contents/{$contentId}/production-status", [
                'production_status' => $badStatus,
                'published_date' => '2026-12-10',
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['production_status']);
        }

        $this->patchJson("/api/creative-desk/contents/{$contentId}/production-status", [
            'production_status' => 'creative:7',
            'published_date' => '2026-12-10',
        ])
            ->assertOk()
            ->assertJsonPath('data.production_status', 'creative:7');

        $this->assertSame('creative:7', Content::findOrFail($contentId)->production_status);
    }
}
