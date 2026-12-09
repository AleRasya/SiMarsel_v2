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
use Tests\TestCase;

class WorksheetContentTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/contents';

    private Account $user;

    private Account $picCreative;

    private Account $picMarketing;

    private Division $creativeDivision;

    private Division $marketingDivision;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $this->user = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->picCreative = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->picMarketing = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketingDivision->id,
            'fullname' => 'Raka Marketing',
            'username' => 'raka.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_guest_receives_401_on_all_worksheet_endpoints(): void
    {
        $content = Content::factory()->create();

        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->getJson(self::ENDPOINT."/{$content->id}")->assertUnauthorized();
        $this->postJson(self::ENDPOINT, [])->assertUnauthorized();
        $this->patchJson(self::ENDPOINT."/{$content->id}", [])->assertUnauthorized();
    }

    public function test_index_returns_only_active_contents_without_duplication_and_supports_all_filters_and_pagination(): void
    {
        $c1 = Content::factory()->create([
            'title' => 'Video ASN Desember',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'creative_status' => 'creative:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
        ]);

        // Attach multiple events to verify list query never duplicates content rows.
        ContentEvent::factory()->count(4)->create([
            'content_id' => $c1->id,
            'user_id' => $this->user->id,
            'field' => 'creative_status',
        ]);

        $c2 = Content::factory()->create([
            'title' => 'Carousel BUMN Desember',
            'app' => 'app:2',
            'type' => 'Carousel',
            'created_date' => '2026-12-06',
            'creative_status' => 'creative:3',
            'pic_account_id' => $this->picMarketing->id,
            'pic_division_id' => $this->marketingDivision->id,
            'archived' => false,
        ]);

        $c3 = Content::factory()->create([
            'title' => 'Singlepost November',
            'app' => 'app:1',
            'type' => 'Singlepost',
            'created_date' => '2026-11-20',
            'creative_status' => 'creative:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
        ]);

        // Archived content must be excluded from list.
        Content::factory()->archived()->create([
            'title' => 'Konten Arsip Desember',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'creative_status' => 'creative:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        $this->actingAs($this->user);

        // Default current_month (2026-12) returns c2 and c1 only (no archived, no Nov, no duplicates).
        $defaultList = $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.date_basis', 'created_date')
            ->assertJsonPath('meta.filter.mode', 'current_month')
            ->assertJsonPath('meta.total', 2)
            ->json('data');

        $this->assertSame([$c2->id, $c1->id], array_column($defaultList, 'id'));

        // Filter apps[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&apps[]=app:1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c1->id);

        // Filter types[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&types[]=Carousel')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c2->id);

        // Filter statuses[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&statuses[]=creative:3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c2->id);

        // Filter pic_ids[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&pic_ids[]='.$this->picCreative->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c1->id);

        // Filter division_ids[].
        $this->getJson(self::ENDPOINT.'?month=2026-12&division_ids[]='.$this->marketingDivision->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c2->id);

        // Filter month=2026-11.
        $this->getJson(self::ENDPOINT.'?month=2026-11')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c3->id);

        // Filter custom date_from + date_to spanning Nov and Dec.
        $this->getJson(self::ENDPOINT.'?date_from=2026-11-15&date_to=2026-12-05')
            ->assertOk()
            ->assertJsonPath('meta.filter.mode', 'date_range')
            ->assertJsonCount(2, 'data');

        // Combined filters.
        $this->getJson(self::ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video&statuses[]=creative:1&pic_ids[]='.$this->picCreative->id.'&division_ids[]='.$this->creativeDivision->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $c1->id);

        // Empty dataset returns 200 with [].
        $this->getJson(self::ENDPOINT.'?month=2026-08')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);

        // Pagination.
        $page1 = $this->getJson(self::ENDPOINT.'?month=2026-12&per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(1, 'data')
            ->json('data.0.id');

        $page2 = $this->getJson(self::ENDPOINT.'?month=2026-12&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data')
            ->json('data.0.id');

        $this->assertSame([$c2->id, $c1->id], [$page1, $page2]);

        // Invalid parameters -> 422.
        $this->getJson(self::ENDPOINT.'?month=2026-12&date_from=2026-12-01&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter']);

        $this->getJson(self::ENDPOINT.'?apps[]=app:unknown&types[]=Reels&per_page=500&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0', 'types.0', 'per_page', 'page']);
    }

    public function test_show_returns_full_detail_with_relations_and_histories_including_archived_and_404_when_missing(): void
    {
        $content = Content::factory()->create([
            'title' => 'Detail Video Lengkap',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 12,
            'upload_date' => '2026-12-15',
            'talent_name' => 'talentName:1',
            'talent_status' => 'talent:2',
            'creative_status' => 'creative:3',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'link' => 'https://drive.google.com/file/d/result-12/view',
            'link_at' => '2026-12-07 09:00:00',
            'sheet' => [
                'concept' => 'Vertikal 9:16',
                'stages' => [['id' => 'stage-1', 'label' => 'Hook', 'script' => 'Halo ASN']],
                'caption_tiktok' => 'Caption TT',
                'caption_instagram' => 'Caption IG',
            ],
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->user->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) $this->picCreative->id,
            'reason' => null,
            'at' => '2026-12-07 08:00:00',
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->user->id,
            'field' => 'upload_date',
            'from_value' => '2026-12-12',
            'to_value' => '2026-12-15',
            'reason' => 'Geser jadwal produksi',
            'at' => '2026-12-07 08:30:00',
        ]);

        ContentEvent::factory()->create([
            'content_id' => $content->id,
            'user_id' => $this->picCreative->id,
            'field' => 'creative_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:3',
            'reason' => null,
            'at' => '2026-12-07 08:45:00',
        ]);

        $archived = Content::factory()->archived()->create(['title' => 'Konten Arsip Detail']);

        $this->actingAs($this->user);

        $this->getJson(self::ENDPOINT."/{$content->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $content->id)
            ->assertJsonPath('data.app_option.id', 'app:1')
            ->assertJsonPath('data.pic.fullname', 'Dimas Creative')
            ->assertJsonPath('data.pic.division.code_division', 'CRT')
            ->assertJsonPath('data.talent.id', 'talentName:1')
            ->assertJsonPath('data.talent_status_option.id', 'talent:2')
            ->assertJsonPath('data.creative_status_option.id', 'creative:3')
            ->assertJsonPath('data.status_label', 'Status Produksi')
            ->assertJsonPath('data.link', 'https://drive.google.com/file/d/result-12/view')
            ->assertJsonPath('data.upload_date', '2026-12-15')
            ->assertJsonPath('data.sheet.concept', 'Vertikal 9:16')
            ->assertJsonCount(1, 'data.assignment_history')
            ->assertJsonCount(1, 'data.deadline_history')
            ->assertJsonCount(1, 'data.creative_status_history')
            ->assertJsonCount(0, 'data.published_date_history');

        // Archived content remains readable (200 OK).
        $this->getJson(self::ENDPOINT."/{$archived->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $archived->id)
            ->assertJsonPath('data.archived', true);

        $this->getJson(self::ENDPOINT.'/999999')
            ->assertNotFound();
    }

    public function test_detail_includes_published_date_history_for_corrections_and_keeps_existing_histories(): void
    {
        $content = Content::factory()->create(['creative_status' => 'creative:6']);
        $patch = fn (array $payload) => $this->actingAs($this->user)
            ->patchJson(self::ENDPOINT."/{$content->id}/creative-status", $payload)
            ->assertOk();

        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 10, 0, 0, 'Asia/Jakarta'));
        $patch(['creative_status' => 'creative:7', 'published_date' => '2026-12-05']);

        $this->travelTo(CarbonImmutable::create(2026, 12, 9, 11, 0, 0, 'Asia/Jakarta'));
        $patch(['creative_status' => 'creative:7', 'published_date' => '2026-12-09']);

        $this->getJson(self::ENDPOINT."/{$content->id}")
            ->assertOk()
            ->assertJsonPath('data.published_date', '2026-12-09')
            ->assertJsonCount(2, 'data.published_date_history')
            ->assertJsonPath('data.published_date_history.0.field', 'published_date')
            ->assertJsonPath('data.published_date_history.0.from_value', '2026-12-05')
            ->assertJsonPath('data.published_date_history.0.to_value', '2026-12-09')
            ->assertJsonPath('data.published_date_history.0.user_id', $this->user->id)
            ->assertJsonPath('data.published_date_history.0.actor_fullname', 'Nadia Marketing')
            ->assertJsonPath('data.published_date_history.0.at', CarbonImmutable::create(2026, 12, 9, 11, 0, 0, 'Asia/Jakarta')->toIso8601String())
            ->assertJsonPath('data.published_date_history.1.from_value', null)
            ->assertJsonPath('data.published_date_history.1.to_value', '2026-12-05')
            ->assertJsonCount(1, 'data.creative_status_history');

        $this->patchJson(self::ENDPOINT."/{$content->id}", ['title' => 'Judul Baru'])
            ->assertOk()
            ->assertJsonCount(2, 'data.published_date_history');
    }

    public function test_store_creates_video_carousel_and_singlepost_with_type_isolated_validation(): void
    {
        $this->actingAs($this->user);

        // 1. Video create (with talent_status and Video sheet).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Video Tips Belajar',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 1,
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'talent_status' => 'talent:1',
            'priority' => 'priority:2',
            'notes' => 'Catatan video',
            'sheet' => [
                'concept' => 'Tempo cepat 30 detik',
                'stages' => [
                    ['id' => 'stage-1', 'label' => 'Hook', 'script' => 'Mulai belajar', 'footage_mode' => 'link', 'footage_url' => 'https://drive.google.com/file/d/clip-1'],
                ],
                'caption_tiktok' => 'Caption TikTok',
                'caption_instagram' => 'Caption IG',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'Video')
            ->assertJsonPath('data.type_no', 1)
            ->assertJsonPath('data.created_date', '2026-12-07')
            ->assertJsonPath('data.talent_status', 'talent:1')
            ->assertJsonPath('data.sheet.caption_tiktok', 'Caption TikTok');

        // 2. Carousel create (same type_no=1 allowed for different type; no talent_status required).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Carousel Ringkasan Materi',
            'app' => 'app:2',
            'type' => 'Carousel',
            'type_no' => 1,
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'sheet' => [
                'theme' => 'Infografis ringkas',
                'slides' => [
                    ['id' => 'slide-1', 'label' => 'Cover', 'text' => 'Judul slide', 'visual_note' => 'Biru navy'],
                ],
                'caption_instagram' => 'Caption Carousel IG',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'Carousel')
            ->assertJsonPath('data.type_no', 1)
            ->assertJsonPath('data.talent_status', null)
            ->assertJsonPath('data.sheet.theme', 'Infografis ringkas');

        // 3. Singlepost create (no talent_status, no stages/slides required).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Singlepost Pengumuman',
            'app' => 'app:1',
            'type' => 'Singlepost',
            'type_no' => 1,
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'sheet' => [
                'reference' => 'https://example.com/ref',
                'visual_hook' => 'Jadwal terbaru',
                'image_direction' => 'Tipografi bersih',
                'body_cta' => 'Simpan postingan ini',
                'caption_instagram' => 'Caption Singlepost IG',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'Singlepost')
            ->assertJsonPath('data.talent_status', null)
            ->assertJsonPath('data.sheet.visual_hook', 'Jadwal terbaru');
    }

    public function test_store_rejects_invalid_fields_cross_type_sheet_archived_options_duplicate_type_no_and_dedicated_fields(): void
    {
        Option::factory()->archived()->create([
            'id' => 'app:archived',
            'key' => 'app',
            'label' => 'App Arsip',
        ]);
        Option::factory()->archived()->create([
            'id' => 'creative:archived',
            'key' => 'creative',
            'label' => 'Status Arsip',
        ]);

        Content::factory()->create(['type' => 'Video', 'type_no' => 7]);

        $this->actingAs($this->user);

        // Missing required fields.
        $this->postJson(self::ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'app', 'type', 'script_status', 'creative_status', 'qc_status']);

        // Unknown type, archived options, duplicate (type, type_no).
        $this->postJson(self::ENDPOINT, [
            'title' => 'Konten Gagal',
            'app' => 'app:archived',
            'type' => 'Reels',
            'script_status' => 'script:999',
            'creative_status' => 'creative:archived',
            'qc_status' => 'qc:999',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['app', 'type', 'script_status', 'creative_status', 'qc_status']);

        $this->postJson(self::ENDPOINT, [
            'title' => 'Nomor Bentrok',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => 7,
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type_no']);

        // Carousel with talent_status and Video-only sheet keys -> 422.
        $this->postJson(self::ENDPOINT, [
            'title' => 'Carousel Salah Field',
            'app' => 'app:1',
            'type' => 'Carousel',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'talent_status' => 'talent:1',
            'sheet' => ['caption_tiktok' => 'Tidak boleh di Carousel'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_status', 'sheet']);

        // Dedicated-endpoint fields rejected on create -> 422.
        $this->postJson(self::ENDPOINT, [
            'title' => 'Konten Field Workflow',
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'published_date' => '2026-12-01',
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/x',
            'upload_date' => '2026-12-20',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pic_account_id', 'pic_division_id', 'published_date', 'talent_name', 'link', 'upload_date']);

        $this->assertSame(1, Content::count());
    }

    public function test_update_modifies_only_payload_fields_and_protects_type_dedicated_fields_and_archived(): void
    {
        $content = Content::factory()->create([
            'title' => 'Judul Awal',
            'app' => 'app:1',
            'type' => 'Carousel',
            'type_no' => 5,
            'notes' => 'Catatan awal',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'upload_date' => '2026-12-20',
            'creative_status' => 'creative:2',
            'sheet' => [
                'theme' => 'Tema awal',
                'slides' => [['id' => 'slide-1', 'label' => 'Cover', 'text' => 'Awal']],
                'caption_instagram' => 'Caption awal',
            ],
        ]);

        $other = Content::factory()->create(['type' => 'Carousel', 'type_no' => 8]);
        $archived = Content::factory()->archived()->create(['title' => 'Arsip Tetap', 'type' => 'Video']);

        $this->actingAs($this->user);

        // Partial PATCH updates only title; notes, sheet, PIC, upload_date, creative_status stay intact.
        $this->patchJson(self::ENDPOINT."/{$content->id}", [
            'title' => 'Judul Diperbarui',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Judul Diperbarui')
            ->assertJsonPath('data.notes', 'Catatan awal')
            ->assertJsonPath('data.sheet.theme', 'Tema awal')
            ->assertJsonPath('data.pic_account_id', $this->picCreative->id)
            ->assertJsonPath('data.upload_date', '2026-12-20')
            ->assertJsonPath('data.creative_status', 'creative:2');

        // PUT with own type_no and valid Carousel sheet succeeds.
        $this->putJson(self::ENDPOINT."/{$content->id}", [
            'type_no' => 5,
            'notes' => 'Catatan baru',
            'sheet' => [
                'theme' => 'Tema baru',
                'slides' => [['id' => 'slide-1', 'label' => 'Cover', 'text' => 'Baru']],
                'caption_instagram' => 'Caption baru',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Catatan baru')
            ->assertJsonPath('data.sheet.theme', 'Tema baru');

        // Rejects type change, duplicate type_no, cross-type sheet, and all dedicated-endpoint fields.
        $this->patchJson(self::ENDPOINT."/{$content->id}", [
            'type' => 'Video',
            'type_no' => $other->type_no,
            'pic_account_id' => $this->picMarketing->id,
            'pic_division_id' => $this->marketingDivision->id,
            'talent_name' => 'talentName:1',
            'link' => 'https://drive.google.com/file/d/abc',
            'upload_date' => '2026-12-25',
            'creative_status' => 'creative:4',
            'talent_status' => 'talent:1',
            'sheet' => ['stages' => []],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'type',
                'type_no',
                'pic_account_id',
                'pic_division_id',
                'talent_name',
                'link',
                'upload_date',
                'creative_status',
                'talent_status',
                'sheet',
            ]);

        // Data unchanged after failed update.
        $this->assertSame('Judul Diperbarui', $content->fresh()->title);
        $this->assertSame('Tema baru', $content->fresh()->sheet['theme']);

        // Archived content is read-only (422) and data stays intact.
        $this->patchJson(self::ENDPOINT."/{$archived->id}", [
            'title' => 'Coba Ubah Arsip',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Konten sudah diarsipkan dan tidak dapat diubah.']);

        $this->assertSame('Arsip Tetap', $archived->fresh()->title);
    }

    public function test_edit_konten_cannot_change_pic_of_posted_content_and_points_to_locked_pic_endpoint(): void
    {
        // Review SAV-55 point 2: PIC is only writable through PATCH /pic, which locks it while Posted.
        $content = Content::factory()->create([
            'type' => 'Video',
            'creative_status' => 'creative:7',
            'published_date' => '2026-12-05',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        $this->actingAs($this->user)
            ->patchJson(self::ENDPOINT."/{$content->id}", [
                'pic_account_id' => $this->picMarketing->id,
                'pic_division_id' => $this->marketingDivision->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.pic_account_id.0', 'Field pic_account_id tidak dapat diubah lewat endpoint ini; gunakan PATCH /api/creative-desk/contents/{content}/pic.');

        $this->actingAs($this->user)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->marketingDivision->id,
                'pic_account_id' => $this->picMarketing->id,
            ])
            ->assertUnprocessable();

        $this->assertSame($this->picCreative->id, (int) $content->fresh()->pic_account_id);
        $this->assertSame($this->creativeDivision->id, (int) $content->fresh()->pic_division_id);
    }

    public function test_production_start_date_and_script_ready_at_follow_create_and_update(): void
    {
        $this->actingAs($this->user);

        $id = $this->postJson(self::ENDPOINT, [
            'title' => 'Konten H-3',
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'production_start_date' => '2026-12-20',
        ])
            ->assertCreated()
            ->assertJsonPath('data.production_start_date', '2026-12-20')
            ->assertJsonPath('data.script_due_date', '2026-12-17')
            ->assertJsonPath('data.script_late', false)
            ->json('data.id');

        $this->assertNull(Content::find($id)->script_ready_at);

        $this->patchJson(self::ENDPOINT."/{$id}", ['script_status' => 'script:2', 'production_start_date' => '2026-12-22'])
            ->assertOk()
            ->assertJsonPath('data.production_start_date', '2026-12-22');
        $readyAt = Content::find($id)->script_ready_at;
        $this->assertNotNull($readyAt);

        // Resending the same Ready status keeps the first timestamp; leaving Ready clears it.
        $this->travel(1)->hours();
        $this->patchJson(self::ENDPOINT."/{$id}", ['script_status' => 'script:2'])->assertOk();
        $this->assertTrue($readyAt->equalTo(Content::find($id)->script_ready_at));

        $this->patchJson(self::ENDPOINT."/{$id}", ['script_status' => 'script:1'])->assertOk();
        $this->assertNull(Content::find($id)->script_ready_at);

        $this->patchJson(self::ENDPOINT."/{$id}", ['production_start_date' => '20-12-2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['production_start_date']);
    }

    public function test_store_rejects_ready_or_posted_initial_status(): void
    {
        foreach (['creative:6', 'creative:7'] as $status) {
            $this->actingAs($this->user)
                ->postJson(self::ENDPOINT, [
                    'title' => 'Langsung '.$status,
                    'app' => 'app:1',
                    'type' => 'Carousel',
                    'script_status' => 'script:1',
                    'creative_status' => $status,
                    'qc_status' => 'qc:1',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['creative_status']);
        }

        $this->assertSame(0, Content::count());
    }

    public function test_store_follows_creative_status_authority_by_division_code(): void
    {
        $payload = [
            'title' => 'Konten Creative',
            'app' => 'app:1',
            'type' => 'Carousel',
            'script_status' => 'script:1',
            'creative_status' => 'creative:4',
            'qc_status' => 'qc:1',
        ];

        // Creative may start a content up to QC.
        $this->actingAs($this->picCreative)->postJson(self::ENDPOINT, $payload)->assertCreated();

        // Other divisions cannot set Status Produksi, even when their display name says Marketing.
        $ops = Account::create([
            'role_id' => $this->user->role_id,
            'division_id' => Division::create(['code_division' => 'OPS', 'name' => 'Marketing Ops'])->id,
            'fullname' => 'Ops Staff',
            'username' => 'ops.staff',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->actingAs($ops)->postJson(self::ENDPOINT, [...$payload, 'title' => 'Konten OPS'])->assertForbidden();

        $this->assertSame(1, Content::count());
    }
}
