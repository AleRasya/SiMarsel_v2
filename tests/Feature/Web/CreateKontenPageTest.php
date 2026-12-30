<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateKontenPageTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;

    private Account $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $this->manager = Account::where('username', 'admin')->firstOrFail();
        $this->employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Siti Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);
    }

    public function test_guest_cannot_open_create_konten(): void
    {
        $this->get('/creative-desk/create-konten')->assertRedirect(route('login'));
    }

    public function test_only_staff_and_freelance_open_on_their_own_tasks(): void
    {
        $expected = [
            Role::ADMIN => 'all',
            Role::MANAGER => 'all',
            Role::SUPERVISOR => 'all',
            Role::EMPLOYEE => 'mine',
            Role::FREELANCE => 'mine',
        ];

        foreach ($expected as $code => $scope) {
            $account = Account::create([
                'role_id' => Role::where('code_role', $code)->value('id'),
                'fullname' => "Scope {$code}",
                'username' => 'scope-'.strtolower($code),
                'password' => 'Scope123!',
            ]);

            $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->assertOk()
                ->assertSee('data-default-scope="'.$scope.'"', false);
        }
    }

    public function test_authenticated_roles_can_open_create_konten_with_worksheet_form_and_detail_views(): void
    {
        foreach ([$this->manager, $this->employee] as $account) {
            $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->assertOk()
                ->assertSee('CreativeDesk')
                ->assertSee('Manajemen Konten')
                ->assertSee('toggleCreativeDeskTheme()', false)
                ->assertSee('x-data="createKonten"', false)
                ->assertSee('Status Produksi')
                ->assertSee('Video')
                ->assertSee('Carousel')
                ->assertSee('Singlepost')
                ->assertSee('Caption TikTok')
                ->assertSee('Caption Instagram')
                ->assertSee('Ringkasan konten')
                ->assertSee('Riwayat Konten')
                ->assertSee('Tutup tanpa menyimpan?')
                ->assertSee('Hapus baris?')
                ->assertSee('Coba Lagi')
                ->assertSee('Pilih PIC Produksi')
                ->assertSee('Tidak ada kandidat PIC Produksi yang tersedia')
                ->assertSee('Edit Status Produksi')
                ->assertSee('@click.stop="openDetail(item.id)" :aria-label="`Detail ${item.title}`"', false)
                ->assertDontSee('Klik baris untuk membuka Detail Konten')
                ->assertSee('aria-controls="worksheet-more-filters"', false)
                ->assertSee('@click="submitForm().then(() => focusFirstFormError())"', false)
                ->assertSee('x-show="formErrors[&#039;notes&#039;]"', false)
                ->assertSee('x-show="formErrors[&#039;sheet.stages.&#039; + idx + &#039;.script&#039;]"', false)
                ->assertSee('Talent (Model / On-Camera)')
                ->assertSee('Kelola Link Hasil')
                ->assertSee('URL Link Hasil')
                ->assertSee('updateContentProductionStatus(', false)
                ->assertSee('ck-deadline-dialog-title', false)
                ->assertSee('ck-edit-deadline-input', false)
                ->assertSee('ck-edit-deadline-reason', false)
                ->assertSee('ck-edit-link-input', false)
                ->assertSee('Pilih PIC Produksi pada Edit Konten')
                ->assertSee('Alasan perubahan deadline')
                ->assertSee('Deadline pertama kali ditetapkan');

            $html = $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->getContent();

            $this->assertSame(
                2,
                preg_match_all('/<template\s+x-if="!item\.archived && canEditAny\(item\)">[\s\S]*?@click="openEdit\(item\)"[\s\S]*?<\/template>/', $html),
                'Worksheet Edit buttons on desktop and mobile must be hidden for archived content and accounts without edit rights.',
            );
        }
    }

    public function test_every_account_gets_the_data_talent_tab_and_the_old_page_is_gone(): void
    {
        foreach ([$this->manager, $this->employee] as $account) {
            $html = $this->actingAs($account)
                ->get('/creative-desk/create-konten?tab=talent')
                ->assertOk()
                ->assertSeeInOrder(['id="tab-konten-konten"', 'Daftar Konten', 'id="tab-konten-talent"', 'Data Talent'], false)
                ->assertSeeInOrder(['id="panel-konten-konten"', 'id="panel-konten-talent"', 'x-data="dataTalent"', 'Daftar Talent'], false)
                // Tambah, Edit, and Hapus show only when GET /talents says meta.can_manage.
                ->assertSeeInOrder(['x-show="canManage"', 'Tambah Talent', 'Belum ada data talent.', 'Hapus Talent?'], false)
                ->getContent();

            $creativeDesk = (string) str($html)->between('aria-label="CreativeDesk"', '</nav>');
            $this->assertStringContainsString('Manajemen Konten', $creativeDesk);
            $this->assertStringNotContainsString('Data Talent', $creativeDesk);

            $this->actingAs($account)->get('/creative-desk/data-talent')->assertNotFound();
        }
    }

    public function test_create_content_buttons_are_rendered_only_for_authorized_accounts(): void
    {
        $mkt = Division::firstOrCreate(['code_division' => 'MKT'], ['name' => 'Marketing']);
        $crt = Division::firstOrCreate(['code_division' => 'CRT'], ['name' => 'Creative']);
        $ops = Division::firstOrCreate(['code_division' => 'OPS'], ['name' => 'Operasional']);

        $make = function (string $roleCode, ?Division $division, string $username): Account {
            return Account::create([
                'role_id' => Role::where('code_role', $roleCode)->value('id'),
                'division_id' => $division?->id,
                'fullname' => 'User '.$username,
                'username' => $username,
                'password' => 'Secret123!',
                'is_active' => true,
            ]);
        };

        $allowed = [
            'admin' => $this->manager,
            'manager' => $make(Role::MANAGER, null, 'mgr.page'),
            'spv_mkt' => $make(Role::SUPERVISOR, $mkt, 'spv.mkt.page'),
            'spv_crt' => $make(Role::SUPERVISOR, $crt, 'spv.crt.page'),
        ];

        foreach ($allowed as $label => $account) {
            $html = $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->assertOk()
                ->getContent();

            $this->assertSame(
                2,
                substr_count($html, "@click=\"openCreate('Video')\""),
                "{$label} should see both Buat Konten buttons (header and empty state).",
            );
        }

        $denied = [
            'emp_no_div' => $this->employee,
            'emp_mkt' => $make(Role::EMPLOYEE, $mkt, 'emp.mkt.page'),
            'emp_crt' => $make(Role::EMPLOYEE, $crt, 'emp.crt.page'),
            'emp_ops' => $make(Role::EMPLOYEE, $ops, 'emp.ops.page'),
            'spv_ops' => $make(Role::SUPERVISOR, $ops, 'spv.ops.page'),
            'frl_mkt' => $make(Role::FREELANCE, $mkt, 'frl.mkt.page'),
            'frl_crt' => $make(Role::FREELANCE, $crt, 'frl.crt.page'),
        ];

        foreach ($denied as $label => $account) {
            $html = $this->actingAs($account)
                ->get('/creative-desk/create-konten')
                ->assertOk()
                ->getContent();

            $this->assertSame(
                0,
                substr_count($html, "@click=\"openCreate('Video')\""),
                "{$label} must not see any Buat Konten button.",
            );
        }
    }
}
