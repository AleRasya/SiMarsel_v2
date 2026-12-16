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
use Tests\TestCase;

class WorksheetContentSummaryTest extends TestCase
{
    use RefreshDatabase;

    private const LIST_ENDPOINT = '/api/creative-desk/contents';

    private const SUMMARY_ENDPOINT = '/api/creative-desk/contents/summary';

    private Account $user;

    private Account $picCreative;

    private Account $picMarketing;

    private Division $creativeDivision;

    private Division $marketingDivision;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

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

    public function test_guest_receives_401_on_summary_endpoint(): void
    {
        $this->getJson(self::SUMMARY_ENDPOINT)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Silakan login terlebih dahulu.']);
    }

    public function test_validation_422_matches_contents_index(): void
    {
        $query = '?deadline=overdue&queue_group=script';

        $listResponse = $this->actingAs($this->user)
            ->getJson(self::LIST_ENDPOINT.$query)
            ->assertUnprocessable();

        $summaryResponse = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.$query)
            ->assertUnprocessable();

        $this->assertSame($listResponse->json('errors'), $summaryResponse->json('errors'));
    }

    public function test_empty_dataset_returns_zeroes_without_error(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.'?month=2026-12')
            ->assertOk();

        $data = $response->json('data');

        $this->assertSame(0, $data['total']);
        $this->assertSame(['Video' => 0, 'Carousel' => 0, 'Singlepost' => 0], $data['by_type']);
        $this->assertSame(0, $data['in_progress']);
        $this->assertSame(0, $data['revision']);
        $this->assertSame(0, $data['posted']);
        $this->assertSame(0, $data['talent_unassigned']);
        $this->assertSame(0, $data['overdue']);
        $this->assertSame(0, $data['no_deadline']);
        $this->assertCount(7, $data['by_production_status']);
        $this->assertSame(0, array_sum(array_column($data['by_production_status'], 'count')));
        $this->assertCount(5, $data['by_talent_status']);
        $this->assertSame(0, array_sum(array_column($data['by_talent_status'], 'count')));
        $this->assertSame('created_date', $response->json('meta.date_basis'));
    }

    public function test_summary_aggregates_all_filtered_rows_across_pages_and_excludes_posted_from_overdue_and_no_deadline(): void
    {
        DB::table('options')->insert([
            [
                'id' => 'creative:99',
                'key' => 'creative',
                'label' => 'Status Arsip Terpakai',
                'semantic' => 'CustomArchive',
                'sort' => 99,
                'archived' => true,
                'category' => 'Status Arsip Terpakai',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'creative:98',
                'key' => 'creative',
                'label' => 'Status Arsip Kosong',
                'semantic' => 'UnusedArchive',
                'sort' => 98,
                'archived' => true,
                'category' => 'Status Arsip Kosong',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'talent:99',
                'key' => 'talent',
                'label' => 'Talent Arsip Kosong',
                'semantic' => 'UnusedTalent',
                'sort' => 99,
                'archived' => true,
                'category' => 'Talent Arsip Kosong',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // 1. Video, Script (in_progress), overdue (2026-12-08 <= 2026-12-09), talent:1
        $this->makeContent([
            'type' => 'Video',
            'production_status' => 'creative:1',
            'talent_status' => 'talent:1',
            'upload_date' => '2026-12-08',
        ]);
        // 2. Video, Revision (revision), no deadline, talent_status null
        $this->makeContent([
            'type' => 'Video',
            'production_status' => 'creative:5',
            'talent_status' => null,
            'upload_date' => null,
        ]);
        // 3. Carousel, Posted (posted), past upload_date => MUST NOT count as overdue
        $this->makeContent([
            'type' => 'Carousel',
            'production_status' => 'creative:7',
            'talent_status' => 'talent:4',
            'upload_date' => '2026-12-05',
        ]);
        // 4. Carousel, Posted (posted), null upload_date => MUST NOT count as no_deadline
        $this->makeContent([
            'type' => 'Carousel',
            'production_status' => 'creative:7',
            'talent_status' => null,
            'upload_date' => null,
        ]);
        // 5. Singlepost, archived production_status (in_progress), due today (not overdue)
        $this->makeContent([
            'type' => 'Singlepost',
            'production_status' => 'creative:99',
            'talent_status' => 'talent:5',
            'upload_date' => '2026-12-10',
        ]);
        // 6. Archived content => excluded on default worksheet view
        $this->makeContent([
            'type' => 'Video',
            'production_status' => 'creative:1',
            'archived' => true,
            'upload_date' => '2026-12-01',
        ]);

        $listResponse = $this->actingAs($this->user)
            ->getJson(self::LIST_ENDPOINT.'?month=2026-12&per_page=2')
            ->assertOk();

        $summaryResponse = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.'?month=2026-12&per_page=2&page=3')
            ->assertOk();

        $data = $summaryResponse->json('data');

        $this->assertSame(5, $listResponse->json('meta.total'));
        $this->assertSame(5, $data['total']);
        $this->assertSame(['Video' => 2, 'Carousel' => 2, 'Singlepost' => 1], $data['by_type']);
        $this->assertSame(2, $data['in_progress']);
        $this->assertSame(1, $data['revision']);
        $this->assertSame(2, $data['posted']);
        $this->assertSame($data['total'], $data['in_progress'] + $data['revision'] + $data['posted']);
        $this->assertSame(1, $data['overdue']);
        $this->assertSame(1, $data['no_deadline']);
        $this->assertSame(2, $data['talent_unassigned']);
        $this->assertSame(
            $data['total'],
            array_sum(array_column($data['by_talent_status'], 'count')) + $data['talent_unassigned'],
        );

        $prodStatusIds = array_column($data['by_production_status'], 'id');
        $this->assertContains('creative:99', $prodStatusIds);
        $this->assertNotContains('creative:98', $prodStatusIds);

        $talentStatusIds = array_column($data['by_talent_status'], 'id');
        $this->assertNotContains('talent:99', $talentStatusIds);
    }

    public function test_summary_total_and_date_basis_match_contents_index_across_every_filter_branch(): void
    {
        // Active contents
        $overdue = $this->makeContent([
            'title' => 'Promo 50%_off Spesial',
            'type' => 'Video',
            'production_status' => 'creative:1',
            'upload_date' => '2026-12-08',
            'created_date' => '2026-12-02',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);
        $dueToday = $this->makeContent([
            'title' => 'Promo 500x Biasa',
            'type' => 'Carousel',
            'production_status' => 'creative:3',
            'upload_date' => '2026-12-10',
            'created_date' => '2026-12-03',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);
        $upcoming = $this->makeContent([
            'title' => 'Upcoming Video',
            'type' => 'Video',
            'production_status' => 'creative:4',
            'upload_date' => '2026-12-12',
            'created_date' => '2026-12-04',
            'pic_account_id' => $this->picMarketing->id,
            'pic_division_id' => $this->marketingDivision->id,
        ]);
        $noDeadline = $this->makeContent([
            'title' => 'Tanpa Deadline',
            'type' => 'Singlepost',
            'production_status' => 'creative:2',
            'upload_date' => null,
            'created_date' => '2026-12-05',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);
        // Archived Posted content: excluded on normal view, included on pic_metric=assigned & completed
        $archivedPosted = $this->makeContent([
            'title' => 'Arsip Selesai',
            'type' => 'Video',
            'production_status' => 'creative:7',
            'upload_date' => '2026-12-06',
            'created_date' => '2026-12-01',
            'archived' => true,
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
        ]);

        ContentEvent::create([
            'content_id' => $overdue->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) $this->picCreative->id,
            'at' => '2026-12-02 10:00:00',
            'by_account_id' => $this->user->id,
        ]);
        ContentEvent::create([
            'content_id' => $archivedPosted->id,
            'field' => 'pic_account_id',
            'from_value' => null,
            'to_value' => (string) $this->picCreative->id,
            'at' => '2026-12-03 10:00:00',
            'by_account_id' => $this->user->id,
        ]);

        $queries = [
            'default created_date' => '?month=2026-12',
            'search wildcard' => '?month=2026-12&search='.rawurlencode('50%_off'),
            'deadline none' => '?month=2026-12&deadline=none',
            'deadline overdue' => '?deadline=overdue&date_to=2026-12-10',
            'deadline due_today' => '?month=2026-12&deadline=due_today',
            'deadline upcoming' => '?month=2026-12&deadline=upcoming',
            'queue_group editing' => '?month=2026-12&queue_group=editing',
            'pic_metric assigned' => '?month=2026-12&pic_metric=assigned&pic_ids[]='.$this->picCreative->id,
            'pic_metric completed' => '?month=2026-12&pic_metric=completed&pic_ids[]='.$this->picCreative->id,
        ];

        $expectedTotals = [
            'default created_date' => 4,
            'search wildcard' => 1,
            'deadline none' => 1,
            'deadline overdue' => 1,
            'deadline due_today' => 1,
            'deadline upcoming' => 1,
            'queue_group editing' => 2,
            'pic_metric assigned' => 2,
            'pic_metric completed' => 1,
        ];

        $summaries = [];
        $listTotals = [];

        foreach ($queries as $label => $query) {
            $list = $this->actingAs($this->user)
                ->getJson(self::LIST_ENDPOINT.$query.'&per_page=1')
                ->assertOk();

            $summary = $this->actingAs($this->user)
                ->getJson(self::SUMMARY_ENDPOINT.$query)
                ->assertOk();

            $listTotals[$label] = $list->json('meta.total');
            $summaries[$label] = $summary->json('data');

            $this->assertSame(
                $expectedTotals[$label],
                $list->json('meta.total'),
                "Unexpected list total for branch: {$label}",
            );
            $this->assertSame(
                $list->json('meta.total'),
                $summary->json('data.total'),
                "Summary total mismatch for branch: {$label}",
            );
            $this->assertSame(
                $list->json('meta.date_basis'),
                $summary->json('meta.date_basis'),
                "date_basis mismatch for branch: {$label}",
            );
        }

        $this->assertSame($listTotals['deadline overdue'], $summaries['default created_date']['overdue']);
        $this->assertSame($listTotals['deadline none'], $summaries['default created_date']['no_deadline']);
        $this->assertSame(0, $summaries['pic_metric completed']['overdue']);
        $this->assertSame(0, $summaries['pic_metric completed']['no_deadline']);
        $this->assertSame(1, $summaries['pic_metric completed']['posted']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeContent(array $overrides = []): Content
    {
        return Content::factory()->create([
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'pic_account_id' => $this->picCreative->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
            ...$overrides,
        ]);
    }
}
