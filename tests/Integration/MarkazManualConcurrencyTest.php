<?php

namespace Tests\Integration;

use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\MarkazSyncRequest;
use App\Models\Platform;
use App\Models\Role;
use App\Services\Markaz\MarkazManualRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MarkazManualConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        // DatabaseMigrations resets data. Refuse every database except explicitly disposable test DBs.
        if (getenv('DB_CONNECTION') !== 'mysql' || ! str_starts_with((string) getenv('DB_DATABASE'), 'simarsel_test_manual_')) {
            $this->markTestSkipped('Requires an explicitly disposable simarsel_test_manual_* MySQL database.');
        }
        parent::setUp();
    }

    public function test_submission_waits_for_other_platform_transaction_then_rejects_active_request(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 14:00:00', 'Asia/Jakarta'));
        config(['markaz.cache_store' => 'database']);
        $platform = Platform::factory()->create();
        $role = Role::create(['code_role' => 'MGR', 'name' => 'Manager']);
        $account = Account::create(['role_id' => $role->id, 'username' => 'concurrency-test', 'fullname' => 'Synthetic', 'password' => 'synthetic1234']);
        MarkazApiToken::create(['token' => 'synthetic', 'expires_at' => now()->addDay()]);
        config(['database.connections.manual_concurrent' => config('database.connections.mysql')]);
        $second = DB::connection('manual_concurrent');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $second->beginTransaction();
        try {
            $second->table('platforms')->where('id', $platform->id)->lockForUpdate()->first();
            $id = $second->table('markaz_sync_requests')->insertGetId(['platform_id' => $platform->id, 'requested_by' => $account->id, 'dataset' => 'downloader',
                'date_from' => '2026-11-25', 'date_to' => '2026-11-25', 'cycle_at' => now(), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
            try {
                app(MarkazManualRequestService::class)->create($platform->id, $account->id, 'downloader', '2026-11-25', '2026-11-25');
                $this->fail('Concurrent create must wait for the platform lock.');
            } catch (QueryException $exception) {
                $this->assertSame(1205, $exception->errorInfo[1] ?? null);
            }
            $second->commit();
            try {
                app(MarkazManualRequestService::class)->create($platform->id, $account->id, 'downloader', '2026-11-25', '2026-11-25');
                $this->fail('Active request must prevent another submission.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('platform_id', $exception->errors());
            }
            $this->assertSame(1, MarkazSyncRequest::count());
            $this->assertSame($id, MarkazSyncRequest::sole()->id);
        } finally {
            while ($second->transactionLevel() > 0) {
                $second->rollBack();
            }
            DB::purge('manual_concurrent');
        }
    }
}
