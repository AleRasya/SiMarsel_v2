<?php

namespace Tests\Feature\Notification;

use App\Models\Account;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationKillSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_composer_provides_initial_state_and_null_when_disabled(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Notification layout',
            'username' => 'notification.layout',
            'password' => 'Secret123!',
        ]);
        $notification = $account->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'task.assigned',
            'data' => ['title' => 'Task'],
        ]);

        $this->actingAs($account)->get('/tasks')->assertOk()
            ->assertSee('"unread_count":1', false)
            ->assertSee('"latest_seq":'.$notification->fresh()->seq, false);

        config(['notifications.enabled' => false]);
        $this->get('/tasks')->assertOk()->assertSee('id="notification-state" type="application/json">null</script>', false);
    }
}
