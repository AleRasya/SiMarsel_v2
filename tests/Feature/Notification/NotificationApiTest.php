<?php

namespace Tests\Feature\Notification;

use App\Models\Account;
use App\Models\Role;
use App\Repositories\AccountRepository;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_has_notifications_relation_and_api_scopes_reads_to_owner(): void
    {
        $this->seed(DatabaseSeeder::class);
        $roleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $first = $this->account($roleId, 'first');
        $second = $this->account($roleId, 'second');
        $first->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'task.assigned', 'data' => ['title' => 'One']]);
        $other = $second->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'task.assigned', 'data' => ['title' => 'Two']]);

        $this->actingAs($first)->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 1);
        $this->actingAs($first)->patchJson('/api/notifications/'.$other->id.'/read')->assertNotFound();
        $this->actingAs($first)->getJson('/api/notifications?module=invalid')->assertUnprocessable();
    }

    public function test_kill_switch_returns_not_found_for_notification_endpoints(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = $this->account((int) Role::where('code_role', Role::EMPLOYEE)->value('id'), 'disabled');
        config(['notifications.enabled' => false]);

        $this->actingAs($account)->getJson('/api/notifications/unread-count')->assertNotFound();
        $this->actingAs($account)->getJson('/api/notifications')->assertNotFound();
        $this->actingAs($account)->patchJson('/api/notifications/00000000-0000-4000-8000-000000000000/read')->assertNotFound();
        $this->actingAs($account)->postJson('/api/notifications/read-all')->assertNotFound();
    }

    public function test_poll_throttle_is_per_account_for_both_read_endpoints(): void
    {
        $this->seed(DatabaseSeeder::class);
        $roleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $first = $this->account($roleId, 'throttle-first');
        $second = $this->account($roleId, 'throttle-second');
        $listAccount = $this->account($roleId, 'throttle-list');
        $this->actingAs($first);
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/notifications/unread-count')->assertOk();
        }
        $this->getJson('/api/notifications/unread-count')->assertTooManyRequests();
        $this->actingAs($second)->getJson('/api/notifications/unread-count')->assertOk();
        $this->actingAs($listAccount);
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/notifications')->assertOk();
        }
        $this->getJson('/api/notifications')->assertTooManyRequests();
        $this->actingAs($second)->getJson('/api/notifications')->assertOk();
    }

    public function test_write_throttle_is_per_account_for_read_and_read_all(): void
    {
        $this->seed(DatabaseSeeder::class);
        $roleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $first = $this->account($roleId, 'write-first');
        $second = $this->account($roleId, 'write-second');
        $readAccount = $this->account($roleId, 'write-read');
        $this->actingAs($first);
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/notifications/read-all')->assertOk();
        }
        $this->postJson('/api/notifications/read-all')->assertTooManyRequests();
        $this->actingAs($second)->postJson('/api/notifications/read-all')->assertOk();
        $this->actingAs($readAccount);
        $id = (string) Str::uuid();
        for ($i = 0; $i < 20; $i++) {
            $this->patchJson('/api/notifications/'.$id.'/read')->assertNotFound();
        }
        $this->patchJson('/api/notifications/'.$id.'/read')->assertTooManyRequests();
        $this->actingAs($second)->patchJson('/api/notifications/'.$id.'/read')->assertNotFound();
    }

    public function test_list_cursor_filters_and_read_all_are_scoped_to_account(): void
    {
        $this->seed(DatabaseSeeder::class);
        $roleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $first = $this->account($roleId, 'cursor-first');
        $other = $this->account($roleId, 'cursor-other');
        foreach (['task.assigned', 'content.assigned', 'markaz.sync_failed'] as $type) {
            $first->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['title' => $type]]);
        }
        $foreign = $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'task.assigned', 'data' => ['title' => 'Foreign']]);

        $page = $this->actingAs($first)->getJson('/api/notifications?per_page=1')->assertOk();
        $cursor = $page->json('meta.next_cursor');
        $this->getJson('/api/notifications?per_page=1&cursor='.urlencode($cursor))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/notifications?module=task&filter=unread')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson('/api/notifications/'.$foreign->id.'/read')->assertNotFound();
        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->assertNull($foreign->fresh()->read_at);
    }

    public function test_delete_account_removes_its_notifications(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = $this->account((int) Role::where('code_role', Role::EMPLOYEE)->value('id'), 'deleted');
        $account->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'task.assigned', 'data' => ['title' => 'Gone']]);

        app(AccountRepository::class)->delete($account);

        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $account->id]);
        $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
    }

    public function test_write_endpoints_require_csrf_token_for_web_session(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = $this->account((int) Role::where('code_role', Role::EMPLOYEE)->value('id'), 'csrf');
        $notification = $account->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'task.assigned',
            'data' => ['title' => 'CSRF check'],
        ]);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            $this->actingAs($account)
                ->withSession(['_token' => 'expected-csrf-token'])
                ->patchJson('/api/notifications/'.$notification->id.'/read')
                ->assertStatus(419);

            $this->actingAs($account)
                ->withSession(['_token' => 'expected-csrf-token'])
                ->postJson('/api/notifications/read-all')
                ->assertStatus(419);

            $this->assertNull($notification->fresh()->read_at);

            $this->actingAs($account)
                ->withSession(['_token' => 'expected-csrf-token'])
                ->withHeader('X-CSRF-TOKEN', 'expected-csrf-token')
                ->patchJson('/api/notifications/'.$notification->id.'/read')
                ->assertOk()
                ->assertJsonPath('data.unread_count', 0);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    private function account(int $roleId, string $name): Account
    {
        return Account::create(['role_id' => $roleId, 'fullname' => $name, 'username' => $name.'.api', 'password' => 'Secret123!']);
    }
}
