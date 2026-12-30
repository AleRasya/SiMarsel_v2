<?php

namespace Tests\Feature\Notification;

use App\Models\Account;
use App\Models\Role;
use App\Services\NotificationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_skips_actor_inactive_and_duplicate_recipients_and_sanitizes_payload(): void
    {
        $this->seed(DatabaseSeeder::class);
        $role = Role::where('code_role', Role::EMPLOYEE)->firstOrFail();
        $actor = $this->account($role, 'actor');
        $recipient = $this->account($role, 'recipient');
        $inactive = $this->account($role, 'inactive', false);

        app(NotificationService::class)->send([$actor->id, $recipient->id, $recipient->id, $inactive->id], 'task.assigned', [
            'title' => '<b>'.str_repeat('x', 110).'</b>',
            'body' => '<script>bad</script>'.str_repeat('y', 130),
            'action_url' => '//evil.test',
        ], $actor);

        $this->assertDatabaseCount('notifications', 1);
        $data = $recipient->notifications()->firstOrFail()->data;
        $this->assertSame(100, mb_strlen($data['title']));
        $this->assertStringNotContainsString('<', $data['title']);
        $this->assertSame(120, mb_strlen($data['body']));
        $this->assertNull($data['action_url']);
    }

    public function test_send_is_discarded_when_outer_transaction_rolls_back(): void
    {
        $this->seed(DatabaseSeeder::class);
        $role = Role::where('code_role', Role::EMPLOYEE)->firstOrFail();
        $recipient = $this->account($role, 'rollback');

        try {
            DB::transaction(function () use ($recipient): void {
                app(NotificationService::class)->send([$recipient->id], 'task.assigned', ['title' => 'Assigned']);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_nested_transaction_waits_for_outer_commit(): void
    {
        $this->seed(DatabaseSeeder::class);
        $recipient = $this->account(Role::where('code_role', Role::EMPLOYEE)->firstOrFail(), 'nested');
        try {
            DB::transaction(function () use ($recipient): void {
                DB::transaction(fn () => app(NotificationService::class)->send([$recipient->id], 'task.assigned', ['title' => 'Nested']));
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertDatabaseCount('notifications', 0);
        DB::transaction(fn () => DB::transaction(fn () => app(NotificationService::class)->send([$recipient->id], 'task.assigned', ['title' => 'Nested'])));
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_action_url_allowlist_rejects_unsafe_and_encoded_urls(): void
    {
        $this->seed(DatabaseSeeder::class);
        $recipient = $this->account(Role::where('code_role', Role::EMPLOYEE)->firstOrFail(), 'url');
        $service = app(NotificationService::class);
        foreach (['/tasks?task=1', '/creative-desk/create-konten?content=9', '/markaz', null] as $url) {
            $service->send([$recipient->id], 'task.assigned', ['title' => 'Safe', 'action_url' => $url]);
        }
        foreach (['//evil.tld', '/\\evil.tld', 'https://evil.tld', 'http://evil.tld/tasks?task=1', 'javascript:alert(1)', '%2F%2Fevil.tld', '/%5Cevil.tld'] as $url) {
            $service->send([$recipient->id], 'task.assigned', ['title' => 'Unsafe', 'action_url' => $url]);
        }
        $urls = $recipient->notifications()->get()->map(fn ($n) => $n->data['action_url'])->all();
        foreach (['/tasks?task=1', '/creative-desk/create-konten?content=9', '/markaz'] as $allowed) {
            $this->assertContains($allowed, $urls);
        }
        $this->assertSame(8, count(array_filter($urls, fn ($url) => $url === null)));
    }

    public function test_kill_switch_prevents_notification_insert(): void
    {
        $this->seed(DatabaseSeeder::class);
        $recipient = $this->account(Role::where('code_role', Role::EMPLOYEE)->firstOrFail(), 'disabled-send');
        config(['notifications.enabled' => false]);

        app(NotificationService::class)->send([$recipient->id], 'task.assigned', ['title' => 'Disabled']);

        $this->assertDatabaseCount('notifications', 0);
    }

    private function account(Role $role, string $name, bool $active = true): Account
    {
        return Account::create([
            'role_id' => $role->id,
            'fullname' => $name,
            'username' => $name.'.notification',
            'password' => 'Secret123!',
            'is_active' => $active,
        ]);
    }
}
