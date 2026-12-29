<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataTalentPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/creative-desk/data-talent')->assertRedirect(route('login'));
    }

    public function test_every_account_opens_the_page_from_the_creativedesk_sidebar(): void
    {
        $employee = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Siti Employee',
            'username' => 'employee',
            'password' => 'Employee123!',
        ]);

        foreach ([Account::where('username', 'admin')->firstOrFail(), $employee] as $account) {
            $response = $this->actingAs($account)
                ->get(route('creative-desk.data-talent.index'))
                ->assertOk()
                ->assertDontSee('CreativeDesk / Data Talent')
                ->assertSeeInOrder(['Data Talent', 'Kelola daftar talent untuk Manajemen Konten', 'Daftar Talent'])
                ->assertSee('x-data="dataTalent"', false)
                // Tambah, Edit, and Hapus show only when GET /talents says meta.can_manage.
                ->assertSee('x-show="canManage"', false)
                ->assertSeeInOrder(['Nama Talent', 'Belum ada data talent.', 'Hapus Data Talent?'], false);

            $creativeDesk = (string) str($response->getContent())->between('aria-label="CreativeDesk"', '</nav>');
            $this->assertMatchesRegularExpression('/Dashboard.*Manajemen Konten.*Data Talent/s', $creativeDesk);
            $this->assertMatchesRegularExpression('/href="'.preg_quote(route('creative-desk.data-talent.index'), '/').'"[^>]*aria-current="page"/s', $creativeDesk);
        }
    }
}
