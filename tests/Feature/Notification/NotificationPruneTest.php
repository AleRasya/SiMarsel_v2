<?php

namespace Tests\Feature\Notification;

use App\Models\Account;
use App\Models\Notification;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_prunes_old_read_and_unread_rows_only_using_config_days(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Prune test', 'username' => 'prune.test', 'password' => 'Secret123!',
        ]);
        $oldRead = $this->notification($account, now()->subDays(91), now()->subDays(91));
        $recentRead = $this->notification($account, now()->subDays(89), now()->subDays(89));
        $oldUnread = $this->notification($account, now()->subDays(181), null);
        $recentUnread = $this->notification($account, now()->subDays(179), null);

        $this->assertSame(2, (new Notification)->pruneAll());
        $this->assertDatabaseMissing('notifications', ['id' => $oldRead]);
        $this->assertDatabaseMissing('notifications', ['id' => $oldUnread]);
        $this->assertDatabaseHas('notifications', ['id' => $recentRead]);
        $this->assertDatabaseHas('notifications', ['id' => $recentUnread]);
    }

    public function test_respects_config_days(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Prune config', 'username' => 'prune.config', 'password' => 'Secret123!',
        ]);
        config(['notifications.prune_read_days' => 30, 'notifications.prune_unread_days' => 40]);
        $read = $this->notification($account, now()->subDays(31), now()->subDays(31));
        $unread = $this->notification($account, now()->subDays(41), null);

        $this->assertSame(2, (new Notification)->pruneAll());
        $this->assertDatabaseMissing('notifications', ['id' => $read]);
        $this->assertDatabaseMissing('notifications', ['id' => $unread]);
    }

    public function test_prunes_more_than_one_thousand_candidates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $account = Account::create([
            'role_id' => Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'fullname' => 'Prune batch', 'username' => 'prune.batch', 'password' => 'Secret123!',
        ]);
        $createdAt = now()->subDays(181);
        foreach (array_chunk(range(1, 2500), 250) as $batch) {
            DB::table('notifications')->insert(array_map(fn () => [
                'id' => (string) Str::uuid(), 'type' => 'task.deadline_reminder', 'notifiable_type' => Account::class,
                'notifiable_id' => $account->id, 'data' => '{}', 'read_at' => null,
                'created_at' => $createdAt, 'updated_at' => $createdAt,
            ], $batch));
        }

        $this->assertSame(2500, (new Notification)->pruneAll());
        $this->assertDatabaseCount('notifications', 0);
    }

    private function notification(Account $account, $createdAt, $readAt): string
    {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id, 'type' => 'task.deadline_reminder', 'notifiable_type' => Account::class,
            'notifiable_id' => $account->id, 'data' => '{}', 'read_at' => $readAt,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);

        return $id;
    }
}
