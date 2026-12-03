<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use App\Services\ContentWorkflowService;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContentEditorAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private int $staffRoleId;

    private Division $marketingDivision;

    private Division $creativeDivision;

    private Division $financeDivision;

    private Account $actor;

    private Account $marketingEditor;

    private Account $creativeEditor;

    private Account $inactiveCreativeEditor;

    private Account $financeAccount;

    private Account $unassignedDivisionAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $this->staffRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->financeDivision = Division::create(['code_division' => 'FIN', 'name' => 'Finance']);

        $this->actor = $this->createAccount('Rina Coordinator', 'rina.coord', $this->marketingDivision->id, true);
        $this->marketingEditor = $this->createAccount('Nadia Marketing', 'nadia.mkt', $this->marketingDivision->id, true);
        $this->creativeEditor = $this->createAccount('Dimas Creative', 'dimas.crt', $this->creativeDivision->id, true);
        $this->inactiveCreativeEditor = $this->createAccount('Budi Former', 'budi.former', $this->creativeDivision->id, false);
        $this->financeAccount = $this->createAccount('Sari Finance', 'sari.fin', $this->financeDivision->id, true);
        $this->unassignedDivisionAccount = $this->createAccount('Tono NoDiv', 'tono.nodiv', null, true);
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $content = Content::factory()->create();

        $this->getJson('/api/creative-desk/editor-candidates')->assertStatus(401);
        $this->getJson("/api/creative-desk/contents/{$content->id}/workflow")->assertStatus(401);
        $this->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
            'editor_account_id' => $this->creativeEditor->id,
        ])->assertStatus(401);
        $this->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
            'talent_name' => 'talentName:1',
        ])->assertStatus(401);
        $this->patchJson("/api/creative-desk/contents/{$content->id}/result-link", [
            'link' => 'https://drive.google.com/file/d/example',
        ])->assertStatus(401);
    }

    public function test_editor_candidates_returns_only_active_marketing_and_creative_accounts(): void
    {
        $response = $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/editor-candidates');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame(
            [$this->creativeEditor->id, $this->marketingEditor->id, $this->actor->id],
            $ids,
        );
        $this->assertNotContains($this->inactiveCreativeEditor->id, $ids);
        $this->assertNotContains($this->financeAccount->id, $ids);
        $this->assertNotContains($this->unassignedDivisionAccount->id, $ids);

        $response->assertJsonPath('data.0.fullname', 'Dimas Creative');
        $response->assertJsonPath('data.0.division.code_division', 'CRT');
        $response->assertJsonPath('data.0.division.name', 'Creative');
    }

    public function test_editor_candidates_returns_empty_list_when_no_eligible_accounts_exist(): void
    {
        Account::query()
            ->whereIn('id', [$this->actor->id, $this->marketingEditor->id, $this->creativeEditor->id])
            ->update(['division_id' => $this->financeDivision->id]);

        $this->actingAs($this->financeAccount)
            ->getJson('/api/creative-desk/editor-candidates')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_assign_and_reassign_editor_records_event_history_without_changing_creative_status(): void
    {
        $content = Content::factory()->create([
            'creative_status' => 'creative:1',
            'editor_account_id' => null,
        ]);

        $firstResponse = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
                'editor_account_id' => $this->creativeEditor->id,
            ]);

        $firstResponse->assertOk()
            ->assertJsonPath('data.editor_account_id', $this->creativeEditor->id)
            ->assertJsonPath('data.editor.fullname', 'Dimas Creative')
            ->assertJsonPath('data.editor.division.name', 'Creative')
            ->assertJsonPath('data.creative_status', 'creative:1')
            ->assertJsonPath('data.status_label', 'Status Produksi')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.from_value', null)
            ->assertJsonPath('data.assignment_history.0.to_value', (string) $this->creativeEditor->id)
            ->assertJsonPath('data.assignment_history.0.user_id', $this->actor->id);

        // Assigning the same editor again is a no-op and must not duplicate history.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
                'editor_account_id' => $this->creativeEditor->id,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.assignment_history');

        $secondResponse = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
                'editor_account_id' => $this->marketingEditor->id,
            ]);

        $secondResponse->assertOk()
            ->assertJsonPath('data.editor_account_id', $this->marketingEditor->id)
            ->assertJsonPath('data.editor.fullname', 'Nadia Marketing')
            ->assertJsonPath('data.editor.division.name', 'Marketing')
            ->assertJsonPath('data.creative_status', 'creative:1')
            ->assertJsonCount(2, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.from_value', (string) $this->creativeEditor->id)
            ->assertJsonPath('data.assignment_history.0.to_value', (string) $this->marketingEditor->id)
            ->assertJsonPath('data.assignment_history.1.from_value', null)
            ->assertJsonPath('data.assignment_history.1.to_value', (string) $this->creativeEditor->id);

        $this->assertSame(
            2,
            ContentEvent::query()->where('content_id', $content->id)->where('field', 'editor_account_id')->count(),
        );
    }

    public function test_assign_editor_rejects_ineligible_accounts_missing_field_empty_string_and_nonexistent_ids(): void
    {
        $content = Content::factory()->create(['editor_account_id' => $this->creativeEditor->id]);

        $invalidPayloads = [
            'inactive account' => ['editor_account_id' => $this->inactiveCreativeEditor->id],
            'other division account' => ['editor_account_id' => $this->financeAccount->id],
            'account without division' => ['editor_account_id' => $this->unassignedDivisionAccount->id],
            'nonexistent account' => ['editor_account_id' => 999999],
            'missing field' => [],
            'empty string' => ['editor_account_id' => ''],
            'spaces only' => ['editor_account_id' => '   '],
            'tab and spaces' => ['editor_account_id' => "\t  \n"],
        ];

        foreach ($invalidPayloads as $label => $payload) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/editor", $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['editor_account_id']);

            $this->assertSame($this->creativeEditor->id, $content->fresh()->editor_account_id, "Failed for case: {$label}");
        }

        // Non-JSON (form-encoded) requests with empty or whitespace values must also be rejected.
        foreach (['', '   '] as $blankFormValue) {
            $this->actingAs($this->actor)
                ->withHeaders(['Accept' => 'application/json'])
                ->patch("/api/creative-desk/contents/{$content->id}/editor", [
                    'editor_account_id' => $blankFormValue,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['editor_account_id']);

            $this->assertSame($this->creativeEditor->id, $content->fresh()->editor_account_id);
        }

        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_unassign_editor_on_active_content_records_history_and_shows_belum_ada_editor(): void
    {
        $content = Content::factory()->create([
            'editor_account_id' => $this->creativeEditor->id,
            'creative_status' => 'creative:1',
            'archived' => false,
        ]);

        $response = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
                'editor_account_id' => null,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.archived', false)
            ->assertJsonPath('data.editor_account_id', null)
            ->assertJsonPath('data.editor', null)
            ->assertJsonPath('data.editor_label', 'Belum ada Editor')
            ->assertJsonPath('data.creative_status', 'creative:1')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.from_value', (string) $this->creativeEditor->id)
            ->assertJsonPath('data.assignment_history.0.to_value', null)
            ->assertJsonPath('data.assignment_history.0.user_id', $this->actor->id);

        // Sending null again when already unassigned is idempotent (no duplicate event).
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/editor", [
                'editor_account_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.editor_label', 'Belum ada Editor')
            ->assertJsonCount(1, 'data.assignment_history');

        $this->assertSame(
            1,
            ContentEvent::query()->where('content_id', $content->id)->where('field', 'editor_account_id')->count(),
        );

        // GET /workflow after unassign shows Belum ada Editor and keeps unassign history.
        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.archived', false)
            ->assertJsonPath('data.editor_account_id', null)
            ->assertJsonPath('data.editor', null)
            ->assertJsonPath('data.editor_label', 'Belum ada Editor')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonPath('data.assignment_history.0.from_value', (string) $this->creativeEditor->id)
            ->assertJsonPath('data.assignment_history.0.to_value', null);
    }

    public function test_archived_content_is_read_only_for_editor_talent_and_result_link(): void
    {
        $initialLink = 'https://drive.google.com/file/d/archived-v1';
        $initialLinkAt = now()->subDay();

        $content = Content::factory()->archived()->create([
            'editor_account_id' => $this->creativeEditor->id,
            'talent_name' => 'talentName:1',
            'link' => $initialLink,
            'link_at' => $initialLinkAt,
            'creative_status' => 'creative:1',
        ]);

        // Reading archived content workflow remains allowed.
        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.archived', true)
            ->assertJsonPath('data.editor_account_id', $this->creativeEditor->id)
            ->assertJsonPath('data.editor_label', 'Dimas Creative')
            ->assertJsonPath('data.talent_name', 'talentName:1')
            ->assertJsonPath('data.link', $initialLink);

        $expectedMessage = 'Konten sudah diarsipkan dan tidak dapat diubah.';

        $mutations = [
            ['editor', ['editor_account_id' => $this->marketingEditor->id]],
            ['editor', ['editor_account_id' => null]],
            ['talent', ['talent_name' => 'talentName:2']],
            ['result-link', ['link' => 'https://drive.google.com/file/d/archived-v2']],
        ];

        foreach ($mutations as [$endpoint, $payload]) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/{$endpoint}", $payload)
                ->assertStatus(422)
                ->assertJsonPath('message', $expectedMessage)
                ->assertJsonPath('errors.content.0', $expectedMessage);
        }

        $fresh = $content->fresh();
        $this->assertTrue($fresh->archived);
        $this->assertSame($this->creativeEditor->id, $fresh->editor_account_id);
        $this->assertSame('talentName:1', $fresh->talent_name);
        $this->assertSame($initialLink, $fresh->link);
        $this->assertSame($initialLinkAt->toDateTimeString(), $fresh->link_at->toDateTimeString());
        $this->assertSame('creative:1', $fresh->creative_status);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());
    }

    public function test_historical_inactive_editor_remains_visible_on_workflow_detail(): void
    {
        $content = Content::factory()->create([
            'editor_account_id' => $this->inactiveCreativeEditor->id,
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/historical',
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.editor_account_id', $this->inactiveCreativeEditor->id)
            ->assertJsonPath('data.editor.fullname', 'Budi Former')
            ->assertJsonPath('data.editor.is_active', false)
            ->assertJsonPath('data.editor.division.code_division', 'CRT')
            ->assertJsonPath('data.editor.division.name', 'Creative')
            ->assertJsonPath('data.talent.id', 'talentName:1')
            ->assertJsonPath('data.talent.label', 'Talent 1')
            ->assertJsonPath('data.link', 'https://drive.google.com/file/d/historical');
    }

    public function test_workflow_detail_handles_empty_editor_talent_link_and_history(): void
    {
        $content = Content::factory()->create([
            'editor_account_id' => null,
            'talent_name' => null,
            'link' => null,
            'link_at' => null,
        ]);

        $this->actingAs($this->actor)
            ->getJson("/api/creative-desk/contents/{$content->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.archived', false)
            ->assertJsonPath('data.editor_account_id', null)
            ->assertJsonPath('data.editor_label', 'Belum ada Editor')
            ->assertJsonPath('data.editor', null)
            ->assertJsonPath('data.talent_name', null)
            ->assertJsonPath('data.talent', null)
            ->assertJsonPath('data.link', null)
            ->assertJsonPath('data.link_at', null)
            ->assertJsonPath('data.assignment_history', []);
    }

    public function test_update_talent_accepts_only_active_talent_name_options_or_null_not_accounts(): void
    {
        $archivedTalent = Option::factory()->archived()->create([
            'id' => 'talentName:99',
            'key' => 'talentName',
            'label' => 'Archived Talent',
        ]);

        $content = Content::factory()->create([
            'editor_account_id' => $this->creativeEditor->id,
            'creative_status' => 'creative:1',
            'talent_name' => null,
        ]);

        // Valid talent option succeeds without touching editor or creative_status.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
                'talent_name' => 'talentName:1',
            ])
            ->assertOk()
            ->assertJsonPath('data.talent_name', 'talentName:1')
            ->assertJsonPath('data.talent.label', 'Talent 1')
            ->assertJsonPath('data.editor_account_id', $this->creativeEditor->id)
            ->assertJsonPath('data.creative_status', 'creative:1');

        // Clearing talent to null is allowed.
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
                'talent_name' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.talent_name', null)
            ->assertJsonPath('data.talent', null);

        // Account ID, non-talent option, archived talent, and unknown ID are rejected.
        foreach ([$this->creativeEditor->id, (string) $this->creativeEditor->id, 'app:1', $archivedTalent->id, 'talentName:999'] as $invalidTalent) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/talent", [
                    'talent_name' => $invalidTalent,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['talent_name']);
        }
    }

    public function test_update_result_link_updates_only_link_and_link_at_without_touching_other_fields(): void
    {
        $initialSheet = ['hook' => 'Intro singkat', 'shots' => 3];

        $content = Content::factory()->create([
            'title' => 'Video Promosi ASN',
            'app' => 'app:1',
            'type' => 'Video',
            'upload_date' => '2026-12-10',
            'script_status' => 'script:2',
            'talent_name' => 'talentName:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'editor_account_id' => $this->creativeEditor->id,
            'notes' => 'Catatan awal',
            'sheet' => $initialSheet,
            'link' => null,
            'link_at' => null,
        ]);

        $response = $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/result-link", [
                'link' => 'https://drive.google.com/file/d/result-v1/view',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.link', 'https://drive.google.com/file/d/result-v1/view')
            ->assertJsonPath('data.creative_status', 'creative:1')
            ->assertJsonPath('data.editor_account_id', $this->creativeEditor->id);

        $this->assertNotNull($response->json('data.link_at'));

        $fresh = $content->fresh();
        $this->assertSame('Video Promosi ASN', $fresh->title);
        $this->assertSame('app:1', $fresh->app);
        $this->assertSame('Video', $fresh->type);
        $this->assertSame('2026-12-10', $fresh->upload_date->toDateString());
        $this->assertSame('script:2', $fresh->script_status);
        $this->assertSame('talentName:1', $fresh->talent_name);
        $this->assertSame('creative:1', $fresh->creative_status);
        $this->assertSame('qc:1', $fresh->qc_status);
        $this->assertSame($this->creativeEditor->id, $fresh->editor_account_id);
        $this->assertSame('Catatan awal', $fresh->notes);
        $this->assertSame($initialSheet, $fresh->sheet);
        $this->assertNotNull($fresh->link_at);

        $linkEvent = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'link')
            ->first();

        $this->assertNotNull($linkEvent);
        $this->assertNull($linkEvent->from_value);
        $this->assertSame('https://drive.google.com/file/d/result-v1/view', $linkEvent->to_value);
        $this->assertSame($this->actor->id, $linkEvent->user_id);

        // Invalid URLs are rejected without modifying stored link.
        foreach (['bukan-url', 'javascript:alert(1)', '   ', ''] as $invalidLink) {
            $this->actingAs($this->actor)
                ->patchJson("/api/creative-desk/contents/{$content->id}/result-link", [
                    'link' => $invalidLink,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['link']);
        }

        $this->assertSame('https://drive.google.com/file/d/result-v1/view', $content->fresh()->link);
    }

    public function test_nonexistent_content_returns_404(): void
    {
        $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/contents/999999/workflow')
            ->assertStatus(404);

        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/editor', [
                'editor_account_id' => $this->creativeEditor->id,
            ])
            ->assertStatus(404);

        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/talent', [
                'talent_name' => 'talentName:1',
            ])
            ->assertStatus(404);

        $this->actingAs($this->actor)
            ->patchJson('/api/creative-desk/contents/999999/result-link', [
                'link' => 'https://drive.google.com/file/d/missing',
            ])
            ->assertStatus(404);
    }

    public function test_assign_editor_reads_previous_value_from_locked_database_row_not_stale_model(): void
    {
        $content = Content::factory()->create(['editor_account_id' => null]);
        $staleModel = Content::findOrFail($content->id);

        // Concurrent DB update happens after route binding loaded $staleModel.
        DB::table('contents')
            ->where('id', $content->id)
            ->update(['editor_account_id' => $this->creativeEditor->id]);

        $service = app(ContentWorkflowService::class);

        // Passing the same ID already stored in DB must be a no-op despite staleModel holding null.
        $service->assignEditor($staleModel, $this->creativeEditor->id, $this->actor);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());

        // Passing a new ID must log from_value from the locked DB row, not staleModel's null.
        $service->assignEditor($staleModel, $this->marketingEditor->id, $this->actor);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'editor_account_id')
            ->sole();

        $this->assertSame((string) $this->creativeEditor->id, $event->from_value);
        $this->assertSame((string) $this->marketingEditor->id, $event->to_value);
    }

    public function test_update_result_link_reads_previous_value_from_locked_database_row_not_stale_model(): void
    {
        $content = Content::factory()->create(['link' => null]);
        $staleModel = Content::findOrFail($content->id);

        $concurrentLink = 'https://drive.google.com/file/d/concurrent-v1';
        $nextLink = 'https://drive.google.com/file/d/concurrent-v2';

        DB::table('contents')
            ->where('id', $content->id)
            ->update(['link' => $concurrentLink]);

        $service = app(ContentWorkflowService::class);

        // Passing the same link already stored in DB must be a no-op despite staleModel holding null.
        $service->updateResultLink($staleModel, $concurrentLink, $this->actor);
        $this->assertSame(0, ContentEvent::query()->where('content_id', $content->id)->count());

        // Passing a different link must log from_value from the locked DB row, not staleModel's null.
        $service->updateResultLink($staleModel, $nextLink, $this->actor);

        $event = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'link')
            ->sole();

        $this->assertSame($concurrentLink, $event->from_value);
        $this->assertSame($nextLink, $event->to_value);
    }

    private function createAccount(string $fullname, string $username, ?int $divisionId, bool $isActive): Account
    {
        return Account::create([
            'role_id' => $this->staffRoleId,
            'division_id' => $divisionId,
            'fullname' => $fullname,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => $isActive,
        ]);
    }
}
