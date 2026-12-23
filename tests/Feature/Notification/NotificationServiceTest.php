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
