<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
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

        foreach ($filterEndpoints as $endpoint) {
            $this->getJson($endpoint.'?month=2026-12&apps[]=app:1&statuses[]=creative:7')->assertOk();

            foreach (['APP:1', 'App:1', 'JadiASN'] as $badApp) {
                $this->getJson($endpoint.'?month=2026-12&apps[]='.urlencode($badApp))
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors(['apps.0' => 'Apps tidak ditemukan.']);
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

        $this->putJson('/api/creative-desk/targets/shared', [
            'app' => 'app:1',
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
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'amount' => 5,
        ])->assertOk();

        foreach (['APP:1', 'App:1', 'JadiASN'] as $badApp) {
            $this->putJson('/api/creative-desk/targets/shared', [
                'app' => $badApp,
                'type' => 'Video',
                'date' => '2026-12-10',
                'amount' => 10,
                'divisions' => [],
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['app' => 'Apps target tidak ditemukan.']);

            $this->putJson('/api/creative-desk/targets/individual', [
                'account_id' => $marketingStaff->id,
                'kpi_type' => 'marketing',
                'app' => $badApp,
                'type' => 'Video',
                'work_date' => '2026-12-10',
                'amount' => 5,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['app' => 'Apps target tidak ditemukan.']);
        }
    }

    public function test_worksheet_and_workflow_accept_exact_option_ids_and_reject_case_variants_and_labels_on_mysql(): void
    {
        $this->actingAs($this->supervisorMarketing);

        $base = [
            'title' => 'Konten Case MySQL',
            'app' => 'app:1',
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

        // Store rejects case variants and display labels.
        foreach ([
            ['app', 'APP:1'],
            ['app', 'JadiASN'],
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
        $this->patchJson("/api/creative-desk/contents/{$contentId}", ['app' => 'app:1', 'priority' => 'priority:1'])
            ->assertOk();
        $this->patchJson("/api/creative-desk/contents/{$contentId}", ['app' => 'APP:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['app']);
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
