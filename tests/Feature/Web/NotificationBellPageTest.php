<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationBellPageTest extends TestCase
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

    public function test_authenticated_dashboard_pages_render_bell_drawer_and_initial_state(): void
    {
        foreach ([$this->manager, $this->employee] as $account) {
            foreach (['/dashboard', '/tasks', '/creative-desk/create-konten'] as $uri) {
                $this->actingAs($account)
                    ->get($uri)
                    ->assertOk()
                    ->assertSee('id="notification-state"', false)
                    ->assertSee('data-notification-trigger="sidebar"', false)
                    ->assertSee('data-notification-trigger="mobile"', false)
                    ->assertSee('data-notification-badge="mobile"', false)
                    ->assertSee('size-11', false)
                    ->assertSee('id="notification-drawer"', false)
                    ->assertSee('x-dialog="$store.notifications.open"', false)
                    ->assertSee('@click="$store.notifications.openNotification(item.raw)"', false)
                    ->assertDontSee('&quot;$store.notifications.openNotification', false)
                    ->assertSee('Tandai semua dibaca')
                    ->assertSee('Semua')
                    ->assertSee('Belum dibaca')
                    ->assertSee('Semua<span class="max-lg:sr-only">&nbsp;modul</span>', false)
                    ->assertSee('Tasklist')
                    ->assertSee('CreativeDesk')
                    ->assertSee('Sistem')
                    ->assertSee('Belum ada notifikasi')
                    ->assertSee('Semua sudah dibaca')
                    ->assertSee('Gagal memuat notifikasi')
                    ->assertSee('Muat Ulang')
                    ->assertDontSee('x-html', false)
                    ->assertDontSee('innerHTML', false)
                    ->assertDontSee('Notifikasi disimpan')
                    ->assertSee('grid shrink-0 grid-cols-4', false);
            }
        }
    }

    public function test_drawer_footer_shows_retention_from_config(): void
    {
        config(['notifications.prune_read_days' => 30, 'notifications.prune_unread_days' => 60]);

        $this->actingAs($this->employee)->get('/tasks')->assertOk()
            ->assertSee('Dihapus otomatis 30 hari setelah dibaca, 60 hari jika belum dibaca');
    }

    public function test_kill_switch_off_hides_bell_and_drawer_and_emits_null_state(): void
    {
        config(['notifications.enabled' => false]);

        $this->actingAs($this->employee)
            ->get('/tasks')
            ->assertOk()
            ->assertSee('<script id="notification-state" type="application/json">null</script>', false)
            ->assertDontSee('data-notification-trigger', false)
            ->assertDontSee('id="notification-drawer"', false);
    }

    public function test_guest_login_page_emits_null_notification_state(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<script id="notification-state" type="application/json">null</script>', false)
            ->assertDontSee('id="notification-drawer"', false);
    }
}
