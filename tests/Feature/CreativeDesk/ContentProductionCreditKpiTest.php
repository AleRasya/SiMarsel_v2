<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContentProductionCreditKpiTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketingDivision;

    private Division $creativeDivision;

    private Division $otherDivision;

    private Account $marketingActor;

    private Account $creativePicOne;

    private Account $creativePicTwo;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = (int) Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->marketingDivision = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->creativeDivision = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->otherDivision = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $this->marketingActor = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativePicOne = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativePicTwo = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Raka Creative',
            'username' => 'raka.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_review_example_credits_posted_content_to_deadline_month_and_revokes_on_revision(): void
    {
        // (a) Deadline 2026-11-30, Ready 2026-12-02, Posted 2026-12-04 -> Nov 1, Dec 0; Revision -> Nov 0.
        $this->travelTo(CarbonImmutable::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-11-30',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:4',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.credited_account_id', null)
            ->assertJsonPath('data.credited_division_id', null);

        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 14, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.credited_account_id', $this->creativePicOne->id)
            ->assertJsonPath('data.credited_division_id', $this->creativeDivision->id)
            ->assertJsonPath('data.credited_account.fullname', 'Dimas Creative')
            ->assertJsonPath('data.credited_division.code_division', Division::CODE_CREATIVE);

        $nov = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $nov['calendar']['realization']);
        $this->assertCount(1, $nov['individual']);
        $this->assertSame($this->creativePicOne->id, $nov['individual'][0]['account_id']);
        $this->assertSame('creative', $nov['individual'][0]['kpi_type']);
        $this->assertSame(1, $nov['individual'][0]['realization']);

        $dec = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $dec['calendar']['realization']);
        $this->assertSame([], $dec['individual']);

        // Roll back from Posted to Revision -> November credit revoked.
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])
            ->assertOk()
            ->assertJsonPath('data.credited_account_id', null)
            ->assertJsonPath('data.credited_division_id', null);

        $novAfterRevision = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $novAfterRevision['calendar']['realization']);
        $this->assertSame([], $novAfterRevision['individual']);
    }

    public function test_ready_status_does_not_grant_kpi_credit(): void
    {
        // (b) Ready grants zero KPI credit.
        $this->travelTo(CarbonImmutable::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:4',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:6',
            ])
            ->assertOk()
            ->assertJsonPath('data.credited_account_id', null)
            ->assertJsonPath('data.credited_division_id', null);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $kpi['calendar']['realization']);
        $this->assertSame([], $kpi['individual']);
        $this->assertSame(0, ContentEvent::where('content_id', $content->id)->where('field', 'credited_account_id')->count());
    }

    public function test_posted_revision_posted_cycle_grants_single_credit_with_complete_event_history(): void
    {
        // (c) Posted -> Revision -> Posted keeps credit = 1 and records complete credited_account_id event trail.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 9, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-12',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $kpi['calendar']['realization']);
        $this->assertCount(1, $kpi['individual']);
        $this->assertSame(1, $kpi['individual'][0]['realization']);

        $creditEvents = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'credited_account_id')
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $creditEvents);
        $this->assertNull($creditEvents[0]->from_value);
        $this->assertSame((string) $this->creativePicOne->id, $creditEvents[0]->to_value);
        $this->assertSame((string) $this->creativePicOne->id, $creditEvents[1]->from_value);
        $this->assertNull($creditEvents[1]->to_value);
        $this->assertNull($creditEvents[2]->from_value);
        $this->assertSame((string) $this->creativePicOne->id, $creditEvents[2]->to_value);
    }

    public function test_changing_pic_before_posted_credits_the_new_pic(): void
    {
        // (d) Changing PIC before Posted gives credit to the replacement PIC when Posted.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 11, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])->assertOk()
            ->assertJsonPath('data.credited_account_id', null);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk()
            ->assertJsonPath('data.credited_account_id', $this->creativePicTwo->id);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data.individual');

        $this->assertCount(1, $kpi);
        $this->assertSame($this->creativePicTwo->id, $kpi[0]['account_id']);
        $this->assertSame(1, $kpi[0]['realization']);
    }

    public function test_changing_pic_after_posted_keeps_credit_on_original_pic(): void
    {
        // (e) Reassigning PIC after Posted leaves credited_account_id & credited_division_id unchanged.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 11, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])->assertOk()
            ->assertJsonPath('data.pic_account_id', $this->creativePicTwo->id)
            ->assertJsonPath('data.credited_account_id', $this->creativePicOne->id)
            ->assertJsonPath('data.credited_division_id', $this->creativeDivision->id);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data.individual');

        $this->assertCount(1, $kpi);
        $this->assertSame($this->creativePicOne->id, $kpi[0]['account_id']);
        $this->assertSame(1, $kpi[0]['realization']);
    }

    public function test_posted_to_revision_reassign_pic_to_posted_credits_revision_pic(): void
    {
        // (f) Posted -> Revision -> change PIC -> Posted transfers credit to the PIC who completed revision.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 11, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:5',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->marketingDivision->id,
                'pic_account_id' => $this->marketingActor->id,
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk()
            ->assertJsonPath('data.credited_account_id', $this->marketingActor->id)
            ->assertJsonPath('data.credited_division_id', $this->marketingDivision->id);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data.individual');

        $this->assertCount(1, $kpi);
        $this->assertSame($this->marketingActor->id, $kpi[0]['account_id']);
        $this->assertSame('marketing', $kpi[0]['kpi_type']);
        $this->assertSame(1, $kpi[0]['realization']);
    }

    public function test_updating_deadline_month_moves_kpi_credit_to_new_deadline_month(): void
    {
        // (g) Moving upload_date from November to December via PATCH /deadline shifts KPI realization to December.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-11-28',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/deadline", [
                'upload_date' => '2026-12-08',
                'reason' => 'Jadwal tayang digeser ke Desember',
            ])->assertOk();

        $nov = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-11')
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $nov['calendar']['realization']);
        $this->assertSame([], $nov['individual']);

        $dec = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $dec['calendar']['realization']);
        $this->assertCount(1, $dec['individual']);
        $this->assertSame(1, $dec['individual'][0]['realization']);
    }

    public function test_archiving_posted_content_preserves_kpi_credit(): void
    {
        // (h) Archiving a Posted content does not remove calendar or individual KPI realization.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk();

        Content::whereKey($content->id)->update(['archived' => true]);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $kpi['calendar']['realization']);
        $this->assertCount(1, $kpi['individual']);
        $this->assertSame($this->creativePicOne->id, $kpi['individual'][0]['account_id']);
        $this->assertSame(1, $kpi['individual'][0]['realization']);
    }

    public function test_marketing_and_creative_pics_are_credited_equally_by_credited_division_snapshot(): void
    {
        // (i) Marketing and Creative PICs follow the same rule; moving account division later preserves kpi_type.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $mktContent = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->marketingDivision->id,
            'pic_account_id' => $this->marketingActor->id,
            'creative_status' => 'creative:6',
        ]);

        $crtContent = Content::factory()->create([
            'upload_date' => '2026-12-11',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        foreach ([$mktContent, $crtContent] as $item) {
            $this->actingAs($this->marketingActor)
                ->patchJson("/api/creative-desk/contents/{$item->id}/creative-status", [
                    'creative_status' => 'creative:7',
                    'published_date' => '2026-12-04',
                ])->assertOk();
        }

        // Move both PICs to Operations after Posting; credited_division_id snapshot preserves their kpi_types.
        $this->marketingActor->update(['division_id' => $this->otherDivision->id]);
        $this->creativePicOne->update(['division_id' => $this->otherDivision->id]);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data.individual');

        $byAccount = collect($kpi)->keyBy('account_id');
        $this->assertSame('marketing', $byAccount[$this->marketingActor->id]['kpi_type']);
        $this->assertSame(1, $byAccount[$this->marketingActor->id]['realization']);
        $this->assertSame('creative', $byAccount[$this->creativePicOne->id]['kpi_type']);
        $this->assertSame(1, $byAccount[$this->creativePicOne->id]['realization']);
    }

    public function test_posted_without_pic_counts_in_calendar_only_without_individual_credit(): void
    {
        // (j) Posted content without PIC adds 1 to calendar and zero individual items.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => null,
            'pic_account_id' => null,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk()
            ->assertJsonPath('data.credited_account_id', null)
            ->assertJsonPath('data.credited_division_id', null);

        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $kpi['calendar']['realization']);
        $this->assertSame([], $kpi['individual']);
    }

    public function test_calendar_target_counts_unique_posted_contents_independently_of_individual_credits(): void
    {
        // (k) 2 Posted contents with different PICs -> calendar realization 2 (direct COUNT(DISTINCT), not summed from individual).
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $first = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $second = Content::factory()->create([
            'upload_date' => '2026-12-12',
            'pic_division_id' => $this->marketingDivision->id,
            'pic_account_id' => $this->marketingActor->id,
            'creative_status' => 'creative:6',
        ]);

        foreach ([$first, $second] as $item) {
            $this->actingAs($this->marketingActor)
                ->patchJson("/api/creative-desk/contents/{$item->id}/creative-status", [
                    'creative_status' => 'creative:7',
                    'published_date' => '2026-12-04',
                ])->assertOk();
        }

        // Filter out individual by pic_ids[] to confirm calendar always reflects unique Posted contents (= 2).
        $kpi = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePicOne->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $kpi['calendar']['realization']);
        $this->assertCount(1, $kpi['individual']);
        $this->assertSame(1, $kpi['individual'][0]['realization']);
    }

    public function test_kpi_pic_ids_and_division_ids_filters_use_credit_snapshot_columns(): void
    {
        // (l) pic_ids[] & division_ids[] filter individual realization by credited_account_id / credited_division_id,
        // even if current pic_account_id changed after Posted or PIC moved divisions later.
        $this->travelTo(CarbonImmutable::create(2026, 12, 4, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk();

        // Reassign PIC to creativePicTwo (Marketing div mismatch aside, use CreativeTwo) after Posted:
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])->assertOk();

        // Filtering by creativePicTwo must return empty individual (current PIC does NOT hold credit).
        $byNewPic = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePicTwo->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertSame([], $byNewPic);

        // Filtering by original credited PIC + Creative division returns the realization.
        $byCreditedPicAndDivision = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&pic_ids[]='.$this->creativePicOne->id.'&division_ids[]='.$this->creativeDivision->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertCount(1, $byCreditedPicAndDivision);
        $this->assertSame(1, $byCreditedPicAndDivision[0]['realization']);

        // Move creativePicOne's current account division to Operations; filtering by Creative division STILL finds credit.
        $this->creativePicOne->update(['division_id' => $this->otherDivision->id]);
        $afterAccountMove = $this->actingAs($this->marketingActor)
            ->getJson('/api/creative-desk/dashboard/kpi?month=2026-12&division_ids[]='.$this->creativeDivision->id)
            ->assertOk()
            ->json('data.individual');
        $this->assertCount(1, $afterAccountMove);
        $this->assertSame($this->creativePicOne->id, $afterAccountMove[0]['account_id']);
    }

    public function test_correcting_published_date_while_posted_does_not_change_credit(): void
    {
        // (m) Updating published_date while already Posted preserves credit and writes zero credited_account_id events.
        $this->travelTo(CarbonImmutable::create(2026, 12, 5, 10, 0, 0, 'Asia/Jakarta'));

        $content = Content::factory()->create([
            'upload_date' => '2026-12-10',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creativePicOne->id,
            'creative_status' => 'creative:6',
        ]);

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-05',
            ])->assertOk();

        // Simulate current PIC changed while Posted, then correct published_date.
        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creativeDivision->id,
                'pic_account_id' => $this->creativePicTwo->id,
            ])->assertOk();

        $this->actingAs($this->marketingActor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/creative-status", [
                'creative_status' => 'creative:7',
                'published_date' => '2026-12-04',
            ])->assertOk()
            ->assertJsonPath('data.credited_account_id', $this->creativePicOne->id)
            ->assertJsonPath('data.credited_division_id', $this->creativeDivision->id)
            ->assertJsonPath('data.published_date', '2026-12-04');

        $this->assertSame(1, ContentEvent::where('content_id', $content->id)->where('field', 'credited_account_id')->count());
    }

    public function test_credit_columns_migration_keeps_legacy_rows_null_and_rolls_back_cleanly(): void
    {
        // (n) New migration adds credited columns, preserves legacy Posted rows as NULL, and down() removes columns cleanly.
        $migration = require database_path('migrations/2026_12_07_140000_add_credit_columns_to_contents_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('contents', 'credited_account_id'));
        $this->assertFalse(Schema::hasColumn('contents', 'credited_division_id'));

        $legacyId = DB::table('contents')->insertGetId([
            'title' => 'Konten Posted Lama Sebelum F8',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-11-30',
            'script_status' => 'script:2',
            'creative_status' => 'creative:7',
            'qc_status' => 'qc:2',
            'priority' => 'priority:1',
            'pic_account_id' => $this->creativePicOne->id,
            'pic_division_id' => $this->creativeDivision->id,
            'published_date' => '2026-11-30',
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('contents', 'credited_account_id'));
        $this->assertTrue(Schema::hasColumn('contents', 'credited_division_id'));

        $legacyRow = DB::table('contents')->where('id', $legacyId)->first();
        $this->assertNull($legacyRow->credited_account_id);
        $this->assertNull($legacyRow->credited_division_id);
    }
}
