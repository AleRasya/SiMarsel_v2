<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ContentStatusUpdateTest extends TestCase
{
    use RefreshDatabase;

    private Account $employee;

    private Account $editor;

    private Division $creativeDivision;

    private Division $otherDivision;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->otherDivision = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $this->employee = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->otherDivision->id,
            'fullname' => 'Rina Operations',
            'username' => 'rina.ops',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->editor = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Dimas Editor',
            'username' => 'dimas.edt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_migration_remaps_legacy_master_statuses_safely_and_is_idempotent(): void
    {
        $migration = require database_path('migrations/2026_12_03_100000_update_create_konten_master_statuses.php');

        // Roll back to legacy master options first.
        $migration->down();

        $this->assertSame('Belum diedit', DB::table('options')->where('id', 'creative:1')->value('label'));
        $this->assertSame('Done', DB::table('options')->where('id', 'creative:2')->value('label'));
        $this->assertSame('Belum take', DB::table('options')->where('id', 'talent:1')->value('label'));
        $this->assertSame('Done', DB::table('options')->where('id', 'talent:2')->value('label'));
        $this->assertSame('Tidak perlu', DB::table('options')->where('id', 'talent:3')->value('label'));

        $c1 = Content::factory()->create([
            'creative_status' => 'creative:1',
            'talent_status' => 'talent:1',
        ]);
        $c2 = Content::factory()->create([
            'creative_status' => 'creative:2',
            'talent_status' => 'talent:2',
        ]);
        $c3 = Content::factory()->create([
            'creative_status' => 'creative:2',
            'talent_status' => 'talent:3',
        ]);

        // Run up() against legacy options + legacy contents.
        $migration->up();

        $this->assertSame('creative:1', $c1->fresh()->creative_status);
        $this->assertSame('talent:1', $c1->fresh()->talent_status);

        $this->assertSame('creative:6', $c2->fresh()->creative_status);
        $this->assertSame('talent:4', $c2->fresh()->talent_status);

        $this->assertSame('creative:6', $c3->fresh()->creative_status);
        $this->assertNull($c3->fresh()->talent_status);

        $this->assertSame(
            ['Script', 'Shooting', 'Editing', 'QC', 'Revision', 'Ready', 'Posted'],
            DB::table('options')->where('key', 'creative')->orderBy('sort')->pluck('label')->all(),
        );
        $this->assertSame(
            ['Menunggu', 'Dijadwalkan', 'Berjalan', 'Selesai', 'Tidak Diperlukan'],
            DB::table('options')->where('key', 'talent')->orderBy('sort')->pluck('label')->all(),
        );

        // Create content with new creative:2 (Shooting), talent:2 (Dijadwalkan), talent:3 (Berjalan) and re-run up().
        $cNew1 = Content::factory()->create([
            'creative_status' => 'creative:2',
            'talent_status' => 'talent:2',
        ]);
        $cNew2 = Content::factory()->create([
            'creative_status' => 'creative:3',
            'talent_status' => 'talent:3',
        ]);

        $migration->up();

        $this->assertSame('creative:2', $cNew1->fresh()->creative_status);
        $this->assertSame('talent:2', $cNew1->fresh()->talent_status);
        $this->assertSame('creative:3', $cNew2->fresh()->creative_status);
        $this->assertSame('talent:3', $cNew2->fresh()->talent_status);

        // Verify rollback down() remaps without overwriting newly mapped target IDs:
        // Shooting/Editing/QC/Revision -> creative:1 (Belum diedit), Ready/Posted -> creative:2 (Done),
        // Dijadwalkan/Berjalan -> talent:1 (Belum take), Selesai -> talent:2 (Done), Tidak Diperlukan -> talent:3 (Tidak perlu).
        $cUpload = Content::factory()->create(['creative_status' => 'creative:6', 'talent_status' => 'talent:4']);
        $cTayang = Content::factory()->create(['creative_status' => 'creative:7', 'talent_status' => 'talent:5']);

        $migration->down();

        $this->assertSame('creative:1', $cNew1->fresh()->creative_status);
        $this->assertSame('talent:1', $cNew1->fresh()->talent_status);
        $this->assertSame('creative:1', $cNew2->fresh()->creative_status);
        $this->assertSame('talent:1', $cNew2->fresh()->talent_status);
        $this->assertSame('creative:2', $cUpload->fresh()->creative_status);
        $this->assertSame('talent:2', $cUpload->fresh()->talent_status);
        $this->assertSame('creative:2', $cTayang->fresh()->creative_status);
        $this->assertSame('talent:3', $cTayang->fresh()->talent_status);
    }

    public function test_guest_receives_401_and_missing_content_returns_404(): void
    {
        $content = Content::factory()->create();

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:2'])
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/talent-status", ['talent_status' => 'talent:2'])
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->actingAs($this->employee);

        $this->patchJson('/api/creative-desk/contents/999999/creative-status', ['creative_status' => 'creative:2'])
            ->assertNotFound();

        $this->patchJson('/api/creative-desk/contents/999999/talent-status', ['talent_status' => 'talent:2'])
            ->assertNotFound();
    }

    public function test_creative_status_allows_free_transitions_logs_history_and_skips_noop(): void
    {
        $content = Content::factory()->create([
            'creative_status' => 'creative:1',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'editor_account_id' => $this->editor->id,
            'upload_date' => '2026-12-15',
        ]);

        // Any logged-in user (even outside Creative/Marketing) can update Status Produksi freely.
        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:4')
            ->assertJsonPath('data.creative_status_option.label', 'QC')
            ->assertJsonPath('data.production_done_at', null)
            ->assertJsonPath('data.talent_status', 'talent:1')
            ->assertJsonPath('data.talent_name', 'talentName:1')
            ->assertJsonCount(1, 'data.creative_status_history')
            ->assertJsonPath('data.creative_status_history.0.field', 'creative_status')
            ->assertJsonPath('data.creative_status_history.0.from_value', 'creative:1')
            ->assertJsonPath('data.creative_status_history.0.to_value', 'creative:4')
            ->assertJsonPath('data.creative_status_history.0.user_id', $this->employee->id)
            ->assertJsonPath('data.creative_status_history.0.actor_fullname', 'Rina Operations');

        // Sending the same status is a no-op and does not add a duplicate event.
        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:4',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.creative_status_history');

        $this->assertSame(1, ContentEvent::where('content_id', $content->id)->where('field', 'creative_status')->count());

        // Transition backwards freely: QC -> Revision -> Editing.
        $this->travel(5)->minutes();
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:5')
            ->assertJsonPath('data.creative_status_option.label', 'Revision')
            ->assertJsonCount(2, 'data.creative_status_history')
            ->assertJsonPath('data.creative_status_history.0.from_value', 'creative:4')
            ->assertJsonPath('data.creative_status_history.0.to_value', 'creative:5')
            ->assertJsonPath('data.creative_status_history.0.user_id', $this->editor->id);

        // assignment_history and deadline_history remain isolated.
        $workflow = $this->actingAs($this->employee)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->json('data');

        $this->assertSame([], $workflow['assignment_history']);
        $this->assertSame([], $workflow['deadline_history']);
        $this->assertCount(2, $workflow['creative_status_history']);
    }

    public function test_production_done_at_lifecycle_and_creative_kpi_realization(): void
    {
        $content = Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-03',
            'upload_date' => '2026-12-10',
            'creative_status' => 'creative:1',
            'production_done_at' => null,
            'editor_account_id' => $this->editor->id,
        ]);

        // Move to Editing: production_done_at stays null, not counted in Creative KPI.
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:3',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', null);

        $kpiBefore = $this->actingAs($this->editor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&editor_ids[]='.$this->editor->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $kpiBefore);

        // Move to Ready (creative:6): sets production_done_at and counts in Creative KPI.
        $uploadAt = CarbonImmutable::create(2026, 12, 3, 11, 30, 0, 'Asia/Jakarta');
        $this->travelTo($uploadAt);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $uploadAt->toIso8601String());

        $kpiAtUpload = $this->actingAs($this->editor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&editor_ids[]='.$this->editor->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertCount(1, $kpiAtUpload);
        $this->assertSame('creative', $kpiAtUpload[0]['kpi_type']);
        $this->assertSame(1, $kpiAtUpload[0]['realization']);

        // Move from Ready (creative:6) to Posted (creative:7) later: preserves original production_done_at.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 15, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $uploadAt->toIso8601String());

        // Move back to Revision (creative:5): clears production_done_at to null and removes from Creative KPI.
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', null);

        $this->assertNull($content->fresh()->production_done_at);

        $kpiAfterRevert = $this->actingAs($this->editor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&editor_ids[]='.$this->editor->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $kpiAfterRevert);
    }

    public function test_production_done_at_full_lifecycle_events_and_archived_protection(): void
    {
        // (a) Revision (creative:5) -> Ready (creative:6): sets production_done_at.
        $content = Content::factory()->create([
            'creative_status' => 'creative:5',
            'production_done_at' => null,
        ]);

        $t1 = CarbonImmutable::create(2026, 12, 3, 11, 0, 0, 'Asia/Jakarta');
        $this->travelTo($t1);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t1->toIso8601String());

        // (b) Ready (creative:6) -> Posted (creative:7): preserves t1.
        $t2 = CarbonImmutable::create(2026, 12, 4, 12, 0, 0, 'Asia/Jakarta');
        $this->travelTo($t2);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t1->toIso8601String());

        // (c) Posted (creative:7) -> Revision (creative:5): clears production_done_at to null.
        $t3 = CarbonImmutable::create(2026, 12, 4, 15, 0, 0, 'Asia/Jakarta');
        $this->travelTo($t3);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:5'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', null);
        $this->assertNull($content->fresh()->production_done_at);

        // (d) Revision (creative:5) -> Ready (creative:6) again: sets new timestamp t4 distinct from t1.
        $t4 = CarbonImmutable::create(2026, 12, 5, 9, 30, 0, 'Asia/Jakarta');
        $this->travelTo($t4);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t4->toIso8601String());
        $this->assertNotSame($t1->toIso8601String(), $t4->toIso8601String());

        // (f) Posted (creative:7) -> Ready (creative:6): preserves existing production_done_at t4.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 14, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t4->toIso8601String());

        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 16, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:6'])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t4->toIso8601String());

        // (e) Direct Editing (creative:3) -> Posted (creative:7) when null: sets fallback timestamp t6.
        $directContent = Content::factory()->create([
            'creative_status' => 'creative:3',
            'production_done_at' => null,
        ]);
        $t6 = CarbonImmutable::create(2026, 12, 6, 10, 15, 0, 'Asia/Jakarta');
        $this->travelTo($t6);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$directContent->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-06',
            ])
            ->assertOk()
            ->assertJsonPath('data.production_done_at', $t6->toIso8601String());

        // (g) Verify every status change recorded a creative_status event with accurate from/to values.
        $events = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'creative_status')
            ->orderBy('id')
            ->get(['from_value', 'to_value'])
            ->map(fn (ContentEvent $e): string => "{$e->from_value}->{$e->to_value}")
            ->all();

        $this->assertSame([
            'creative:5->creative:6',
            'creative:6->creative:7',
            'creative:7->creative:5',
            'creative:5->creative:6',
            'creative:6->creative:7',
            'creative:7->creative:6',
        ], $events);

        $directEvents = ContentEvent::query()
            ->where('content_id', $directContent->id)
            ->where('field', 'creative_status')
            ->get();
        $this->assertCount(1, $directEvents);
        $this->assertSame('creative:3', $directEvents->first()->from_value);
        $this->assertSame('creative:7', $directEvents->first()->to_value);

        // (h) Archived content returns 422 and preserves production_done_at with no new event.
        $archivedAt = '2026-12-03 10:00:00';
        $archived = Content::factory()->archived()->create([
            'creative_status' => 'creative:6',
            'production_done_at' => $archivedAt,
        ]);

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$archived->id}/creative-status", ['creative_status' => 'creative:5'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame($archivedAt, $archived->fresh()->production_done_at?->format('Y-m-d H:i:s'));
        $this->assertSame(0, ContentEvent::where('content_id', $archived->id)->count());
    }

    public function test_creative_status_rejects_invalid_archived_and_wrong_key_options(): void
    {
        Option::factory()->archived()->create([
            'id' => 'creative:archived',
            'key' => 'creative',
            'label' => 'Arsip Status',
            'semantic' => 'Arsip',
            'sort' => 99,
        ]);

        $content = Content::factory()->create(['creative_status' => 'creative:1']);
        $archivedContent = Content::factory()->archived()->create(['creative_status' => 'creative:1']);

        $this->actingAs($this->employee);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creative_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creative_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creative_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'talent:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creative_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creative_status']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['creative_status']);

        $this->patchJson("/api/creative-desk/contents/{$archivedContent->id}/creative-status", ['creative_status' => 'creative:2'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('creative:1', $archivedContent->fresh()->creative_status);
        $this->assertSame(0, ContentEvent::where('content_id', $archivedContent->id)->count());
    }

    public function test_talent_status_updates_on_video_clears_with_explicit_null_and_stays_isolated_from_talent_name(): void
    {
        $video = Content::factory()->create([
            'type' => 'Video',
            'talent_status' => null,
            'talent_name' => 'talentName:1',
            'creative_status' => 'creative:1',
        ]);

        $this->actingAs($this->employee);

        foreach ([
            'talent:1' => 'Menunggu',
            'talent:2' => 'Dijadwalkan',
            'talent:3' => 'Berjalan',
            'talent:4' => 'Selesai',
            'talent:5' => 'Tidak Diperlukan',
        ] as $optionId => $expectedLabel) {
            $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", [
                'talent_status' => $optionId,
            ])
                ->assertOk()
                ->assertJsonPath('data.talent_status', $optionId)
                ->assertJsonPath('data.talent_status_option.label', $expectedLabel)
                ->assertJsonPath('data.talent_name', 'talentName:1')
                ->assertJsonPath('data.creative_status', 'creative:1');
        }

        // Updating talent_name via PATCH /talent must not touch talent_status.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent", [
            'talent_name' => 'talentName:2',
        ])
            ->assertOk()
            ->assertJsonPath('data.talent_name', 'talentName:2')
            ->assertJsonPath('data.talent_status', 'talent:5');

        // Clearing talent_status via explicit JSON null works and leaves talent_name intact.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", [
            'talent_status' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.talent_status', null)
            ->assertJsonPath('data.talent_status_option', null)
            ->assertJsonPath('data.talent_name', 'talentName:2');
    }

    public function test_talent_status_rejects_non_video_archived_blank_missing_and_invalid_options(): void
    {
        Option::factory()->archived()->create([
            'id' => 'talent:archived',
            'key' => 'talent',
            'label' => 'Arsip Take',
            'semantic' => 'Arsip',
            'sort' => 99,
        ]);

        $video = Content::factory()->create(['type' => 'Video', 'talent_status' => 'talent:1']);
        $carousel = Content::factory()->create(['type' => 'Carousel', 'talent_status' => null]);
        $singlepost = Content::factory()->create(['type' => 'Singlepost', 'talent_status' => null]);
        $archivedVideo = Content::factory()->archived()->create(['type' => 'Video', 'talent_status' => 'talent:1']);

        $this->actingAs($this->employee);

        // Non-Video rejected with 422 (both option ID and explicit null).
        $this->patchJson("/api/creative-desk/contents/{$carousel->id}/talent-status", ['talent_status' => 'talent:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status' => 'Status Take hanya berlaku untuk konten bertipe Video.']);

        $this->patchJson("/api/creative-desk/contents/{$singlepost->id}/talent-status", ['talent_status' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status' => 'Status Take hanya berlaku untuk konten bertipe Video.']);

        // Missing field, blank, whitespace rejected with 422.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        // Wrong key, archived option, nonexistent option rejected with 422.
        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'creative:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'talentName:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'talent:archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        $this->patchJson("/api/creative-desk/contents/{$video->id}/talent-status", ['talent_status' => 'talent:999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status']);

        // Archived content rejected with 422.
        $this->patchJson("/api/creative-desk/contents/{$archivedVideo->id}/talent-status", ['talent_status' => 'talent:2'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('talent:1', $video->fresh()->talent_status);
        $this->assertSame('talent:1', $archivedVideo->fresh()->talent_status);
    }

    public function test_production_queue_reflects_status_updates_and_excludes_tayang(): void
    {
        $content = Content::factory()->create([
            'created_date' => '2026-12-03',
            'upload_date' => '2026-12-10',
            'creative_status' => 'creative:1',
            'published_date' => null,
        ]);

        $this->actingAs($this->employee);

        // Starts in Script.
        $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.groups.0.count', 1);

        // Move to Shooting -> enters Editing bucket.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", ['creative_status' => 'creative:2'])
            ->assertOk();

        $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.groups.1.count', 1);

        // Move to Posted -> excluded from production queue entirely.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '2026-12-03',
        ])
            ->assertOk();

        $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.mapped_total', 0)
            ->assertJsonPath('data.unmapped_count', 0);
    }

    public function test_posted_requires_valid_non_future_wib_published_date_and_forbids_it_on_non_posted(): void
    {
        $content = Content::factory()->create([
            'creative_status' => 'creative:6',
            'published_date' => null,
            'published_by' => null,
        ]);

        $this->actingAs($this->employee);

        // (a) Target Posted without published_date -> 422, status unchanged, no events.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->assertSame('creative:6', $content->fresh()->creative_status);
        $this->assertNull($content->fresh()->published_date);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());

        // (b) Target Posted with tomorrow WIB -> 422.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '2026-12-04',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        // (k) Wrong date format (07-12-2026 and invalid calendar date) -> 422.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '07-12-2026',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '2026-02-30',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        // (f) Non-Posted target with published_date -> 422.
        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:5',
            'published_date' => '2026-12-03',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:6',
            'published_date' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        // (d) Midnight boundary in WIB: 2026-12-07 23:30 WIB (= 2026-12-07 16:30 UTC).
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 23, 30, 0, 'Asia/Jakarta'));

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '2026-12-08',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published_date']);

        $this->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '2026-12-07',
        ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-07');

        // (e) Past date -> 200 OK.
        $pastContent = Content::factory()->create(['creative_status' => 'creative:6']);
        $this->patchJson("/api/creative-desk/contents/{$pastContent->id}/creative-status", [
            'creative_status' => 'creative:7',
            'published_date' => '2026-11-15',
        ])
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-11-15');
    }

    public function test_posted_saves_published_date_actor_history_corrections_and_preserves_on_revert(): void
    {
        $content = Content::factory()->create([
            'creative_status' => 'creative:6',
            'published_date' => null,
            'published_by' => null,
        ]);

        // (c) & (n) Ready -> Posted with today WIB saves published_date, published_by, and both events + resource fields.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-07',
            ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-07')
            ->assertJsonPath('data.published_by.id', $this->employee->id)
            ->assertJsonPath('data.published_by.fullname', 'Rina Operations')
            ->assertJsonCount(1, 'data.creative_status_history')
            ->assertJsonCount(1, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.field', 'published_date')
            ->assertJsonPath('data.published_date_history.0.from_value', null)
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-07')
            ->assertJsonPath('data.published_date_history.0.user_id', $this->employee->id)
            ->assertJsonPath('data.published_date_history.0.actor_fullname', 'Rina Operations');

        $this->assertSame($this->employee->id, $content->fresh()->published_by);

        // (g) Posted -> Revision preserves published_date and published_by.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 11, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:5')
            ->assertJsonPath('data.published_date', '2026-12-07')
            ->assertJsonPath('data.published_by.id', $this->employee->id)
            ->assertJsonCount(2, 'data.creative_status_history')
            ->assertJsonCount(1, 'data.published_date_history');

        // (h) Revision -> Posted with same old date (confirmation): status event logged, NO new published_date event.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 12, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-07',
            ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-07')
            ->assertJsonPath('data.published_by.id', $this->employee->id)
            ->assertJsonCount(3, 'data.creative_status_history')
            ->assertJsonCount(1, 'data.published_date_history');

        // Back to Revision, then (i) Revision -> Posted with new date: updates published_date, published_by, logs event.
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 13, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])
            ->assertOk();

        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 14, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-06',
            ])
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-12-06')
            ->assertJsonPath('data.published_by.id', $this->editor->id)
            ->assertJsonCount(5, 'data.creative_status_history')
            ->assertJsonCount(2, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.from_value', '2026-12-07')
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-06');

        // (j) Already Posted, send creative:7 with corrected date -> updates date & published_by, logs published_date only (NO creative_status event).
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 15, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('data.creative_status', 'creative:7')
            ->assertJsonPath('data.published_date', '2026-12-05')
            ->assertJsonPath('data.published_by.id', $this->employee->id)
            ->assertJsonCount(5, 'data.creative_status_history')
            ->assertJsonCount(3, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.from_value', '2026-12-06')
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-05');

        // Sending same status and same date while Posted is a pure no-op.
        $this->actingAs($this->editor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('data.published_by.id', $this->employee->id)
            ->assertJsonCount(5, 'data.creative_status_history')
            ->assertJsonCount(3, 'data.published_date_history');
    }

    public function test_posted_rejects_archived_content_and_rolls_back_atomically_on_event_failure(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        // (l) Archived content returns 422 and keeps published_date intact.
        $archived = Content::factory()->archived()->create([
            'creative_status' => 'creative:6',
            'published_date' => '2026-12-01',
            'published_by' => $this->editor->id,
        ]);

        $this->actingAs($this->employee)
            ->patchJson("/api/creative-desk/contents/{$archived->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-07',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('creative:6', $archived->fresh()->creative_status);
        $this->assertSame('2026-12-01', $archived->fresh()->published_date?->toDateString());
        $this->assertSame(0, ContentEvent::where('content_id', $archived->id)->count());

        // (m) Atomicity: if ContentEvent insertion fails, status, production_done_at, published_date, and published_by roll back.
        $content = Content::factory()->create([
            'creative_status' => 'creative:6',
            'production_done_at' => null,
            'published_date' => null,
            'published_by' => null,
        ]);

        ContentEvent::creating(function (): void {
            throw new RuntimeException('Simulated event failure');
        });

        try {
            $response = $this->actingAs($this->employee)
                ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                    'creative_status' => 'creative:7',
                    'published_date' => '2026-12-07',
                ]);

            $response->assertStatus(500);
        } finally {
            ContentEvent::flushEventListeners();
        }

        $fresh = $content->fresh();
        $this->assertSame('creative:6', $fresh->creative_status);
        $this->assertNull($fresh->production_done_at);
        $this->assertNull($fresh->published_date);
        $this->assertNull($fresh->published_by);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->count());
    }
}
