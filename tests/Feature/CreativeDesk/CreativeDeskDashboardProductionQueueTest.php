<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreativeDeskDashboardProductionQueueTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/dashboard/production-queue';

    private Account $admin;

    private Division $creative;

    private Division $marketing;

    private Account $editorActive;

    private Account $editorInactive;

    private Account $marketingStaff;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();

        $this->creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->editorActive = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->editorInactive = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Sinta Eks Creative',
            'username' => 'sinta.off',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $this->marketingStaff = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketing->id,
            'fullname' => 'Ayu Marketing',
            'username' => 'ayu.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_guest_receives_401_and_invalid_filters_return_422(): void
    {
        $this->getJson(self::ENDPOINT)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);

        $this->actingAs($this->admin);

        $this->getJson(self::ENDPOINT.'?month=2026-12&date_from=2026-12-01&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter']);

        $this->getJson(self::ENDPOINT.'?date_from=2026-12-20&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);

        $this->getJson(self::ENDPOINT.'?apps[]=unknown:1&types[]=Reels&statuses[]=script:1&division_ids[]=999&editor_ids[]=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['apps.0', 'types.0', 'statuses.0', 'division_ids.0', 'editor_ids.0']);
    }

    public function test_empty_dataset_returns_200_with_five_zero_groups_and_zero_totals(): void
    {
        $this->actingAs($this->editorActive)
            ->getJson(self::ENDPOINT.'?month=2026-08')
            ->assertOk()
            ->assertJsonPath('data.date_basis', 'upload_date')
            ->assertJsonPath('data.date_basis_fallback', 'created_date')
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.mapped_total', 0)
            ->assertJsonPath('data.unmapped_count', 0)
            ->assertJsonPath('data.groups', [
                ['key' => 'script', 'label' => 'Skrip', 'count' => 0, 'criteria' => ['script_semantic' => 'Draft', 'creative_semantic' => ['Belum'], 'qc_semantic' => '']],
                ['key' => 'editing', 'label' => 'Editing', 'count' => 0, 'criteria' => ['script_semantic' => 'Ready', 'creative_semantic' => ['Belum'], 'qc_semantic' => '']],
                ['key' => 'qc', 'label' => 'QC', 'count' => 0, 'criteria' => ['script_semantic' => 'Ready', 'creative_semantic' => ['Done'], 'qc_semantic' => '']],
                ['key' => 'revision', 'label' => 'Revisi', 'count' => 0, 'criteria' => ['script_semantic' => 'Ready', 'creative_semantic' => ['Belum', 'Done'], 'qc_semantic' => 'Revisi']],
                ['key' => 'upload', 'label' => 'Upload', 'count' => 0, 'criteria' => ['script_semantic' => 'Ready', 'creative_semantic' => ['Done'], 'qc_semantic' => 'Done']],
            ]);
    }

    public function test_groups_all_five_stages_mutually_exclusively_including_null_deadline_null_editor_and_video_pending_talent(): void
    {
        // Skrip: Draft + Belum + Belum QC, including null upload_date and null editor_account_id.
        $this->insertContent([
            'title' => 'Skrip draft tanpa deadline dan editor',
            'upload_date' => null,
            'editor_account_id' => null,
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
        ]);

        // Editing: Video with Ready script and Belum take talent enters Editing (talent_status is ignored).
        $this->insertContent([
            'title' => 'Video belum take talent',
            'type' => 'Video',
            'script_status' => 'script:2',
            'talent_status' => 'talent:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
        ]);
        $this->insertContent([
            'title' => 'Carousel editing',
            'type' => 'Carousel',
            'script_status' => 'script:2',
            'talent_status' => 'talent:3',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
        ]);

        // QC: Ready + Done + Belum QC.
        $qcContentId = $this->insertContent([
            'title' => 'Menunggu QC',
            'script_status' => 'script:2',
            'creative_status' => 'creative:2',
            'qc_status' => 'qc:1',
        ]);

        // Multiple events on one content must not duplicate its queue count.
        DB::table('events')->insert([
            [
                'content_id' => $qcContentId,
                'user_id' => $this->marketingStaff->id,
                'field' => 'script_status',
                'from_value' => 'script:1',
                'to_value' => 'script:2',
                'reason' => null,
                'at' => '2026-12-05 09:00:00',
            ],
            [
                'content_id' => $qcContentId,
                'user_id' => $this->editorActive->id,
                'field' => 'creative_status',
                'from_value' => 'creative:1',
                'to_value' => 'creative:2',
                'reason' => null,
                'at' => '2026-12-06 11:00:00',
            ],
        ]);

        // Revisi: Ready + Revisi with both creative Done and creative Belum.
        $this->insertContent([
            'title' => 'Revisi creative done',
            'script_status' => 'script:2',
            'creative_status' => 'creative:2',
            'qc_status' => 'qc:3',
        ]);
        $this->insertContent([
            'title' => 'Revisi creative belum',
            'script_status' => 'script:2',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:3',
        ]);

        // Upload: Ready + Done + QC Done, unpublished (published_url/published_by alone do not exclude).
        $this->insertContent([
            'title' => 'Siap upload',
            'script_status' => 'script:2',
            'creative_status' => 'creative:2',
            'qc_status' => 'qc:2',
            'published_date' => null,
            'published_url' => 'https://example.com/draft-preview',
            'published_by' => $this->admin->id,
        ]);

        // Excluded: published content (published_date filled) and archived content.
        $this->insertContent([
            'title' => 'Sudah tayang',
            'script_status' => 'script:2',
            'creative_status' => 'creative:2',
            'qc_status' => 'qc:2',
            'published_date' => '2026-12-09',
        ]);
        $this->insertContent([
            'title' => 'Arsip aktif',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'archived' => true,
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame('upload_date', $data['date_basis']);
        $this->assertSame('created_date', $data['date_basis_fallback']);
        $this->assertSame(7, $data['total']);
        $this->assertSame(7, $data['mapped_total']);
        $this->assertSame(0, $data['unmapped_count']);
        $this->assertSame([
            'script' => 1,
            'editing' => 2,
            'qc' => 1,
            'revision' => 2,
            'upload' => 1,
        ], array_column($data['groups'], 'count', 'key'));

        foreach ($data['groups'] as $group) {
            $this->assertArrayNotHasKey('percentage', $group);
            $this->assertIsArray($group['criteria']['creative_semantic']);
        }
    }

    public function test_inconsistent_and_unknown_status_combinations_go_to_unmapped_without_forcing_into_buckets(): void
    {
        DB::table('options')->insert([
            'id' => 'qc:hold',
            'key' => 'qc',
            'label' => 'Hold',
            'semantic' => 'Hold',
            'sort' => 99,
            'archived' => false,
            'category' => 'Hold',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Inconsistent 1: Draft script but creative Done.
        $this->insertContent(['script_status' => 'script:1', 'creative_status' => 'creative:2', 'qc_status' => 'qc:1']);
        // Inconsistent 2: Draft script but QC Done.
        $this->insertContent(['script_status' => 'script:1', 'creative_status' => 'creative:1', 'qc_status' => 'qc:2']);
        // Inconsistent 3: Draft script with QC Revisi stays unmapped.
        $this->insertContent(['script_status' => 'script:1', 'creative_status' => 'creative:2', 'qc_status' => 'qc:3']);
        // Inconsistent 4: Ready script, creative Belum, but QC Done.
        $this->insertContent(['script_status' => 'script:2', 'creative_status' => 'creative:1', 'qc_status' => 'qc:2']);
        // Unknown semantic: qc:hold.
        $this->insertContent(['script_status' => 'script:2', 'creative_status' => 'creative:2', 'qc_status' => 'qc:hold']);

        // Valid content alongside anomalies.
        $this->insertContent(['script_status' => 'script:1', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1']);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(6, $data['total']);
        $this->assertSame(1, $data['mapped_total']);
        $this->assertSame(5, $data['unmapped_count']);
        $this->assertSame([
            'script' => 1,
            'editing' => 0,
            'qc' => 0,
            'revision' => 0,
            'upload' => 0,
        ], array_column($data['groups'], 'count', 'key'));
    }

    public function test_resolves_custom_option_ids_by_semantic_instead_of_hardcoded_ids(): void
    {
        DB::table('options')->insert([
            [
                'id' => 'script:custom_ready',
                'key' => 'script',
                'label' => 'Skrip Siap Custom',
                'semantic' => 'Ready',
                'sort' => 90,
                'archived' => false,
                'category' => 'Custom',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'creative:custom_done',
                'key' => 'creative',
                'label' => 'Edit Selesai Custom',
                'semantic' => 'Done',
                'sort' => 90,
                'archived' => false,
                'category' => 'Custom',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'qc:custom_rev',
                'key' => 'qc',
                'label' => 'Revisi Custom',
                'semantic' => 'Revisi',
                'sort' => 90,
                'archived' => false,
                'category' => 'Custom',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->insertContent([
            'script_status' => 'script:custom_ready',
            'creative_status' => 'creative:custom_done',
            'qc_status' => 'qc:custom_rev',
        ]);

        $data = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['mapped_total']);
        $this->assertSame(0, $data['unmapped_count']);
        $this->assertSame(1, array_column($data['groups'], 'count', 'key')['revision']);
    }

    public function test_applies_upload_date_period_with_created_date_fallback_and_shared_filters_while_retaining_inactive_editors(): void
    {
        // Q1 case 1: upload_date inside Dec, created_date in Nov -> INCLUDED (backlog with Dec deadline).
        $this->insertContent([
            'title' => 'Backlog Nov deadline Des',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-12-03',
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:2',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'editor_account_id' => $this->editorInactive->id,
        ]);

        // Q1 case 2: upload_date outside Dec (Nov 30), created_date inside Dec -> EXCLUDED.
        $this->insertContent([
            'title' => 'Upload Nov created Des',
            'created_date' => '2026-12-02',
            'upload_date' => '2026-11-30',
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:2',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'editor_account_id' => $this->editorActive->id,
        ]);

        // Q1 case 3: upload_date NULL, created_date inside Dec -> INCLUDED (enters Skrip).
        $this->insertContent([
            'title' => 'Draft tanpa deadline dibuat Des',
            'created_date' => '2026-12-02',
            'upload_date' => null,
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'editor_account_id' => null,
        ]);

        // Q1 case 4: upload_date NULL, created_date outside Dec (Nov 28) -> EXCLUDED.
        $this->insertContent([
            'title' => 'Draft tanpa deadline dibuat Nov',
            'created_date' => '2026-11-28',
            'upload_date' => null,
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'editor_account_id' => null,
        ]);

        // Upper inclusive boundary: upload_date on last day of Dec (Dec 31) -> INCLUDED.
        $this->insertContent([
            'title' => 'Batas akhir Des',
            'created_date' => '2026-12-10',
            'upload_date' => '2026-12-31',
            'app' => 'app:2',
            'type' => 'Carousel',
            'script_status' => 'script:2',
            'creative_status' => 'creative:2',
            'qc_status' => 'qc:1',
            'editor_account_id' => $this->editorActive->id,
        ]);

        // Exclusive boundary: upload_date on first day of next month (Jan 1) -> EXCLUDED.
        $this->insertContent([
            'title' => 'Batas awal Jan',
            'created_date' => '2026-12-20',
            'upload_date' => '2027-01-01',
            'app' => 'app:1',
            'type' => 'Video',
            'script_status' => 'script:2',
            'creative_status' => 'creative:2',
            'qc_status' => 'qc:1',
            'editor_account_id' => $this->editorActive->id,
        ]);

        $defaultCurrentMonth = $this->actingAs($this->admin)->getJson(self::ENDPOINT)->assertOk()->json('data');
        $this->assertSame('current_month', $defaultCurrentMonth['filter']['mode']);
        $this->assertSame('upload_date', $defaultCurrentMonth['date_basis']);
        $this->assertSame('created_date', $defaultCurrentMonth['date_basis_fallback']);
        $this->assertSame(3, $defaultCurrentMonth['total']);

        $decAll = $this->actingAs($this->admin)->getJson(self::ENDPOINT.'?month=2026-12')->assertOk()->json('data');
        $this->assertSame(3, $decAll['total']);
        $this->assertSame(
            ['script' => 1, 'editing' => 1, 'qc' => 1, 'revision' => 0, 'upload' => 0],
            array_column($decAll['groups'], 'count', 'key'),
        );

        // Custom range 2026-12-01..2026-12-15 matches Dec 3 upload_date (Editing) and Dec 2 fallback (Skrip), excludes Dec 31.
        $customRange = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?date_from=2026-12-01&date_to=2026-12-15')
            ->assertOk()
            ->json('data');
        $this->assertSame('date_range', $customRange['filter']['mode']);
        $this->assertSame(2, $customRange['total']);
        $this->assertSame(
            ['script' => 1, 'editing' => 1, 'qc' => 0, 'revision' => 0, 'upload' => 0],
            array_column($customRange['groups'], 'count', 'key'),
        );

        // Filter apps[] + types[] + editor_ids[] (inactive account retained).
        $filtered = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video&editor_ids[]='.$this->editorInactive->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $filtered['total']);
        $this->assertSame(
            ['script' => 0, 'editing' => 1, 'qc' => 0, 'revision' => 0, 'upload' => 0],
            array_column($filtered['groups'], 'count', 'key'),
        );

        // Filter statuses[] = creative:2 + division_ids[] = CRT -> only Dec 31 QC row matches.
        $byStatusAndDivision = $this->actingAs($this->admin)
            ->getJson(self::ENDPOINT.'?month=2026-12&statuses[]=creative:2&division_ids[]='.$this->creative->id)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $byStatusAndDivision['total']);
        $this->assertSame(
            ['script' => 0, 'editing' => 0, 'qc' => 1, 'revision' => 0, 'upload' => 0],
            array_column($byStatusAndDivision['groups'], 'count', 'key'),
        );
    }

    public function test_endpoint_counts_match_direct_sql_query_for_same_filters(): void
    {
        $rows = [
            // Fallback NULL upload_date with Dec created_date -> Skrip.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-02', 'upload_date' => null, 'script_status' => 'script:1', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            // Backlog Nov created_date with Dec upload_date -> Editing.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-11-25', 'upload_date' => '2026-12-03', 'script_status' => 'script:2', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorInactive->id, 'published_date' => null, 'archived' => false],
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-10', 'script_status' => 'script:2', 'creative_status' => 'creative:2', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-12', 'script_status' => 'script:2', 'creative_status' => 'creative:2', 'qc_status' => 'qc:3', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'script_status' => 'script:2', 'creative_status' => 'creative:2', 'qc_status' => 'qc:2', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            // Unmapped anomaly.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'script_status' => 'script:1', 'creative_status' => 'creative:2', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            // Excluded: upload_date in Nov even though created_date in Dec.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-05', 'upload_date' => '2026-11-30', 'script_status' => 'script:2', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            // Excluded: upload_date NULL and created_date in Nov.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-11-28', 'upload_date' => null, 'script_status' => 'script:1', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
            // Excluded: published and archived.
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'script_status' => 'script:2', 'creative_status' => 'creative:2', 'qc_status' => 'qc:2', 'editor_account_id' => $this->editorActive->id, 'published_date' => '2026-12-09', 'archived' => false],
            ['app' => 'app:1', 'type' => 'Video', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'script_status' => 'script:2', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => true],
            // Excluded by app/type filter.
            ['app' => 'app:2', 'type' => 'Carousel', 'created_date' => '2026-12-04', 'upload_date' => '2026-12-15', 'script_status' => 'script:1', 'creative_status' => 'creative:1', 'qc_status' => 'qc:1', 'editor_account_id' => $this->editorActive->id, 'published_date' => null, 'archived' => false],
        ];

        foreach ($rows as $i => $row) {
            $this->insertContent(array_merge(['title' => 'Queue SQL #'.$i], $row));
        }

        $query = '?month=2026-12&apps[]=app:1&types[]=Video&division_ids[]='.$this->creative->id;
        $api = $this->actingAs($this->admin)->getJson(self::ENDPOINT.$query)->assertOk()->json('data');

        // Independent raw SQL baseline until Worksheet Create Konten (SAV-11 / SAV-51) connects to live data on dev.
        $sql = DB::selectOne(
            "SELECT
                COUNT(DISTINCT c.id) AS total,
                COALESCE(SUM(CASE WHEN os.semantic = 'Draft' AND oc.semantic = 'Belum' AND oq.semantic = '' THEN 1 ELSE 0 END), 0) AS script_cnt,
                COALESCE(SUM(CASE WHEN os.semantic = 'Ready' AND oc.semantic = 'Belum' AND oq.semantic = '' THEN 1 ELSE 0 END), 0) AS editing_cnt,
                COALESCE(SUM(CASE WHEN os.semantic = 'Ready' AND oc.semantic = 'Done' AND oq.semantic = '' THEN 1 ELSE 0 END), 0) AS qc_cnt,
                COALESCE(SUM(CASE WHEN os.semantic = 'Ready' AND oc.semantic IN ('Belum', 'Done') AND oq.semantic = 'Revisi' THEN 1 ELSE 0 END), 0) AS revision_cnt,
                COALESCE(SUM(CASE WHEN os.semantic = 'Ready' AND oc.semantic = 'Done' AND oq.semantic = 'Done' THEN 1 ELSE 0 END), 0) AS upload_cnt
            FROM contents c
            LEFT JOIN options os ON os.id = c.script_status AND os.key = 'script'
            LEFT JOIN options oc ON oc.id = c.creative_status AND oc.key = 'creative'
            LEFT JOIN options oq ON oq.id = c.qc_status AND oq.key = 'qc'
            WHERE c.archived = 0
              AND c.published_date IS NULL
              AND (
                  (c.upload_date >= '2026-12-01' AND c.upload_date < '2027-01-01')
                  OR (c.upload_date IS NULL AND c.created_date >= '2026-12-01' AND c.created_date < '2027-01-01')
              )
              AND c.app = 'app:1'
              AND c.type = 'Video'
              AND EXISTS (SELECT 1 FROM accounts a WHERE a.id = c.editor_account_id AND a.division_id = ?)",
            [$this->creative->id],
        );

        $expectedGroups = [
            'script' => (int) $sql->script_cnt,
            'editing' => (int) $sql->editing_cnt,
            'qc' => (int) $sql->qc_cnt,
            'revision' => (int) $sql->revision_cnt,
            'upload' => (int) $sql->upload_cnt,
        ];

        $this->assertSame((int) $sql->total, $api['total']);
        $this->assertSame(array_sum($expectedGroups), $api['mapped_total']);
        $this->assertSame((int) $sql->total - array_sum($expectedGroups), $api['unmapped_count']);
        $this->assertSame($expectedGroups, array_column($api['groups'], 'count', 'key'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function test_reopened_production_reenters_queue_despite_retained_publication_date(): void
    {
        DB::table('options')->insert([
            'id' => 'creative:revision_test', 'key' => 'creative', 'label' => 'Revision',
            'semantic' => 'Revision', 'sort' => 90, 'archived' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('options')->insert([
            'id' => 'creative:posted_test', 'key' => 'creative', 'label' => 'Posted',
            'semantic' => 'Posted', 'sort' => 91, 'archived' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = $this->insertContent([
            'creative_status' => 'creative:posted_test', 'published_date' => '2026-12-02',
        ]);
        $endpoint = self::ENDPOINT.'?month=2026-12';
        $this->actingAs($this->admin)->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);

        DB::table('contents')->where('id', $id)->update(['creative_status' => 'creative:revision_test']);
        $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.groups.3.count', 1);

        DB::table('contents')->where('id', $id)->update(['archived' => true]);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);

        DB::table('contents')->where('id', $id)->update(['archived' => false, 'upload_date' => '2026-11-30']);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);

        DB::table('contents')->where('id', $id)->update([
            'upload_date' => '2026-12-15', 'creative_status' => 'creative:posted_test',
        ]);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_new_production_statuses_drive_queue_without_legacy_tuple_or_id_assumptions(): void
    {
        foreach (['Script', 'Shooting', 'Editing', 'QC', 'Revision', 'Ready', 'Posted', 'Unknown'] as $semantic) {
            $id = 'creative:test_'.strtolower($semantic);
            DB::table('options')->insert([
                'id' => $id, 'key' => 'creative', 'label' => $semantic,
                'semantic' => $semantic, 'sort' => 90, 'archived' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->insertContent(['creative_status' => $id]);
        }

        $data = $this->actingAs($this->admin)->getJson(self::ENDPOINT.'?month=2026-12')
            ->assertOk()->json('data');

        $this->assertSame(7, $data['total']);
        $this->assertSame(6, $data['mapped_total']);
        $this->assertSame(1, $data['unmapped_count']);
        $this->assertSame([1, 2, 1, 1, 1], array_column($data['groups'], 'count'));
        $this->assertSame(['Script', 'Editing', 'QC', 'Revision', 'Ready'], array_column($data['groups'], 'label'));
    }

    private function insertContent(array $overrides = []): int
    {
        return (int) DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Antrean Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-15',
            'script_status' => 'script:1',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->marketingStaff->id,
            'editor_account_id' => $this->editorActive->id,
            'published_date' => null,
            'archived' => false,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
