<?php

namespace Tests\Feature\Notification;

use App\Models\Account;
use App\Models\Role;
use App\Services\NotificationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_migration_creates_indexes_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_23_000001_create_notifications_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('notifications'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('notifications'));
        $indexes = collect(Schema::getIndexes('notifications'))->pluck('name')->all();
        $this->assertCount(4, array_intersect(['idx_notif_recipient_unread', 'idx_notif_recipient_seq', 'uq_notif_recipient_dedupe', 'idx_notif_prune'], $indexes));
        $migration->down();
        $this->assertFalse(Schema::hasTable('notifications'));
        $migration->up();
    }

    public function test_notification_api_cursor_filters_read_scope_validation_and_payload_shape(): void
    {
        $this->seed(DatabaseSeeder::class);
        $role = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $owner = $this->account($role, 'coverage-owner');
        $other = $this->account($role, 'coverage-other');
        for ($i = 0; $i < 25; $i++) {
            $owner->notifications()->create(['id' => (string) Str::uuid(), 'type' => $i % 2 ? 'content.assigned' : 'task.assigned', 'data' => ['title' => "Item $i"]]);
        }
        $latest = $owner->notifications()->reorder()->latest('seq')->firstOrFail();
        $otherItem = $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'task.assigned', 'data' => ['title' => 'Foreign']]);

        $this->actingAs($owner)->getJson('/api/notifications/unread-count')->assertOk()
            ->assertJsonPath('data.unread_count', 25)->assertJsonPath('data.latest_seq', (int) $latest->seq);
        $first = $this->getJson('/api/notifications?per_page=20')->assertOk();
        $ids1 = collect($first->json('data'))->pluck('id')->all();
        $this->travel(2)->seconds();
        $owner->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'content.assigned', 'data' => ['title' => 'Inserted']]);
        $second = $this->getJson('/api/notifications?per_page=20&cursor='.urlencode($first->json('meta.next_cursor')))->assertOk();
        $ids2 = collect($second->json('data'))->pluck('id')->all();
        $this->assertCount(20, $ids1);
        $this->assertCount(5, $ids2);
        $this->assertSame([], array_values(array_intersect($ids1, $ids2)));
        $this->getJson('/api/notifications?filter=unread&module=creative_desk')->assertOk()->assertJsonCount(13, 'data');
        foreach (['per_page=31', 'module=foo', 'filter=x', 'per_page=nope&module=foo&filter=x'] as $query) {
            $this->getJson('/api/notifications?'.$query)->assertUnprocessable();
        }

        $read = $owner->notifications()->firstOrFail();
        $this->patchJson('/api/notifications/'.$read->id.'/read')->assertOk()->assertJsonPath('data.unread_count', 25);
        $stamp = $read->fresh()->read_at;
        $this->travel(5)->seconds();
        $this->patchJson('/api/notifications/'.$read->id.'/read')->assertOk();
        $this->assertTrue($stamp->equalTo($read->fresh()->read_at));
        $this->patchJson('/api/notifications/'.$otherItem->id.'/read')->assertNotFound();
        $this->patchJson('/api/notifications/123/read')->assertNotFound();
        $this->postJson('/api/notifications/read-all')->assertOk();
        $this->assertNull($otherItem->fresh()->read_at);
        $payload = $this->getJson('/api/notifications')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('notifiable_type', $payload);
        $this->assertArrayNotHasKey('notifiable_id', $payload);
        $this->assertArrayNotHasKey('dedupe_key', $payload);
    }

    public function test_same_second_notifications_keep_insert_order_and_popup_query_returns_only_new_unread_actions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = $this->account((int) Role::where('code_role', Role::EMPLOYEE)->value('id'), 'seq-owner');
        $this->freezeTime(); // every row shares one created_at, so only seq can order them
        $create = fn (string $type, string $title) => $owner->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['title' => $title]]);
        $old = $create('task.assigned', 'Old');
        $first = $create('task.assigned', 'First');
        $second = $create('content.assigned', 'Second');
        $create('task.comment_added', 'Info');
        $readAction = $create('task.assigned', 'Read');
        $readAction->markAsRead();

        $this->actingAs($owner)->getJson('/api/notifications/unread-count')->assertOk()
            ->assertJsonPath('data.latest_seq', (int) $readAction->fresh()->seq);
        $this->assertSame(['Read', 'Info', 'Second', 'First', 'Old'], collect($this->getJson('/api/notifications')->json('data'))->pluck('data.title')->all());

        $popup = $this->getJson('/api/notifications?filter=unread&severity=action&after_seq='.$old->fresh()->seq)->assertOk();
        $this->assertSame(['Second', 'First'], collect($popup->json('data'))->pluck('data.title')->all());
        $this->assertSame((int) $second->fresh()->seq, $popup->json('data.0.seq'));
        foreach (['after_seq=-1', 'after_seq=abc', 'severity=info'] as $query) {
            $this->getJson('/api/notifications?'.$query)->assertUnprocessable();
        }
    }

    public function test_notification_api_requires_auth_and_rejects_inactive_accounts(): void
    {
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
        $this->seed(DatabaseSeeder::class);
        $account = $this->account((int) Role::where('code_role', Role::EMPLOYEE)->value('id'), 'coverage-inactive');
        $account->update(['is_active' => false]);
        $this->actingAs($account)->getJson('/api/notifications/unread-count')->assertForbidden();
    }

    public function test_notification_insert_failure_does_not_abort_business_transaction_or_log_payload_pii(): void
    {
        $this->seed(DatabaseSeeder::class);
        $recipient = $this->account((int) Role::where('code_role', Role::EMPLOYEE)->value('id'), 'coverage-failing');
        DB::unprepared(DB::getDriverName() === 'mysql'
            ? "CREATE TRIGGER fail_notification_insert BEFORE INSERT ON notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'delivery failed'"
            : "CREATE TRIGGER fail_notification_insert BEFORE INSERT ON notifications BEGIN SELECT RAISE(ABORT, 'delivery failed'); END");
        Log::shouldReceive('warning')->once()->with('Notification delivery failed.', [
            'type' => 'task.assigned',
            'exception' => QueryException::class,
        ]);

        DB::table('options')->insert(['id' => 'test-business-row', 'key' => 'test', 'label' => 'saved']);
        app(NotificationService::class)->send([$recipient->id], 'task.assigned', [
            'title' => 'Private customer title', 'body' => 'private customer detail',
        ]);

        $this->assertDatabaseHas('options', ['id' => 'test-business-row']);
        $this->assertDatabaseCount('notifications', 0);
        DB::unprepared('DROP TRIGGER fail_notification_insert');
    }

    private function account(int $role, string $name): Account
    {
        return Account::create(['role_id' => $role, 'fullname' => $name, 'username' => $name, 'password' => 'Secret123!']);
    }
}
