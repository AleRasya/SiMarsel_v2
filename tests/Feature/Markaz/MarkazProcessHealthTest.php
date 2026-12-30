<?php

namespace Tests\Feature\Markaz;

use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarkazProcessHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00', 'Asia/Jakarta'));
        config(['markaz.base_url' => 'https://markaz.test', 'markaz.cache_store' => 'database', 'markaz.request_attempts' => 1]);
        Http::preventStrayRequests();
        MarkazApiToken::create(['token' => 'synthetic-key', 'expires_at' => now()->addMonth()]);
        $this->actingAs(Account::create(['role_id' => Role::firstOrCreate(['code_role' => 'MGR'], ['name' => 'MGR'])->id,
            'username' => 'manager', 'fullname' => 'Manager', 'password' => 'synthetic1234']));
    }

    private function queue(): array
    {
        return $this->getJson('/api/markaz')->assertOk()->json('queue');
    }

    private function scheduleRun(): void
    {
        $this->artisan('schedule:run')->assertSuccessful();
    }

    private function workOneJob(): void
    {
        $platform = Platform::factory()->create();
        $this->postJson('/api/markaz/resync', ['platform_id' => $platform->id, 'dataset' => 'downloader', 'date_from' => '2026-12-22', 'date_to' => '2026-12-22'])->assertAccepted();
        Http::fake(['*' => Http::response([], 500)]);
        $this->artisan('queue:work', ['connection' => 'markaz', '--queue' => 'markaz-manual', '--once' => true, '--timeout' => 900])->assertSuccessful();
    }

    public function test_neither_process_is_reported_alive_before_it_has_ever_run(): void
    {
        $queue = $this->queue();

        $this->assertFalse($queue['scheduler']['alive']);
        $this->assertNull($queue['scheduler']['seen_at']);
        $this->assertFalse($queue['worker']['alive']);
    }

    public function test_scheduler_mark_is_written_by_the_real_schedule_and_expires_without_touching_the_worker(): void
    {
        $this->scheduleRun();

        $queue = $this->queue();
        $this->assertTrue($queue['scheduler']['alive']);
        $this->assertFalse($queue['worker']['alive'], 'only the stopped process is reported');

        $this->travel(config('markaz.heartbeat.scheduler_seconds') + 1)->seconds();
        $this->assertFalse($this->queue()['scheduler']['alive']);

        $this->scheduleRun();
        $this->assertTrue($this->queue()['scheduler']['alive'], 'the warning clears once the mark is fresh again');
    }

    public function test_worker_mark_is_written_by_a_real_worker_and_expires_without_touching_the_scheduler(): void
    {
        $this->workOneJob();

        $queue = $this->queue();
        $this->assertTrue($queue['worker']['alive']);
        $this->assertFalse($queue['scheduler']['alive']);

        $this->travel(config('markaz.heartbeat.worker_seconds') + 1)->seconds();
        $this->assertFalse($this->queue()['worker']['alive']);
    }

    public function test_a_worker_inside_a_long_job_is_alive_while_it_holds_the_reservation_only(): void
    {
        $insert = fn (int $reservedAt) => DB::table('jobs')->insert(['queue' => 'markaz-manual', 'payload' => '{}', 'attempts' => 1,
            'reserved_at' => $reservedAt, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);

        $insert(now()->subSeconds(900)->timestamp);
        $this->assertTrue($this->queue()['worker']['alive'], 'a job running for 15 minutes is within its timeout');

        DB::table('jobs')->delete();
        $insert(now()->subSeconds(1200)->timestamp);
        $this->assertFalse($this->queue()['worker']['alive'], 'a reservation older than the timeout no longer proves anything');
    }

    public function test_marks_are_not_written_for_other_queue_connections(): void
    {
        event(new Looping('database', 'default'));

        $this->assertFalse($this->queue()['worker']['alive']);

        event(new Looping('markaz', 'markaz-sync'));
        $this->assertTrue($this->queue()['worker']['alive'], 'an idle worker loop is enough');
    }

    public function test_page_wires_the_process_warnings_and_the_expired_label(): void
    {
        $this->withoutVite()->get('/markaz')->assertOk()
            ->assertSee('processWarnings', false)
            ->assertSeeInOrder(['>Status</h2>', 'Refresh status', 'Sinkronisasi rutin', 'x-text="schedulerWarning"', 'Antrean Markaz', 'x-text="workerWarning"'], false)
            ->assertSee('border-amber-200 bg-amber-50 text-amber-800', false)
            ->assertDontSee('Sinkronisasi otomatis berhenti.')
            ->assertSee('requestLabel(request)', false)
            ->assertSee('Token Markaz kedaluwarsa. Perbarui token sebelum menarik ulang data.');
    }
}
