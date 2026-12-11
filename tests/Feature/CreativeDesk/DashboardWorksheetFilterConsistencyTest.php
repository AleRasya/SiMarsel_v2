<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardWorksheetFilterConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private Account $actor;

    private Account $ayu;

    private Account $bima;

    private Account $citra;

    private Division $creative;

    private Division $marketing;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);

        $this->creative = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->marketing = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->actor = $this->account('Nadia Marketing', 'nadia.mkt', $this->marketing);
        $this->ayu = $this->account('Ayu Creative', 'ayu.crt', $this->creative);
        $this->bima = $this->account('Bima Creative', 'bima.crt', $this->creative);
        $this->citra = $this->account('Citra Marketing', 'citra.mkt', $this->marketing);

        $this->seedContents();
        $this->actingAs($this->actor);
    }

    public function test_deadline_counts_match_worksheet_under_shared_dimension_filters(): void
    {
        $filters = [
            '',
            '&apps[]=app:1',
            '&types[]=Video',
            '&pic_ids[]='.$this->ayu->id,
            '&division_ids[]='.$this->creative->id,
            '&statuses[]=creative:1&statuses[]=creative:3',
            '&apps[]=app:1&types[]=Video&division_ids[]='.$this->creative->id.'&pic_ids[]='.$this->ayu->id,
        ];

        foreach ($filters as $filter) {
            $categories = $this->getJson('/api/creative-desk/dashboard/deadlines?month=2026-12'.$filter)
                ->assertOk()->json('data.categories');

            foreach ($categories as $category) {
                if ($category['deadline_to'] === null) {
                    $this->assertSame(0, $category['count'], "deadline {$category['key']} filter {$filter}");

                    continue;
                }

                $query = 'deadline='.$category['key'].'&date_to='.$category['deadline_to'].$filter;
                if ($category['deadline_from'] !== null) {
                    $query .= '&date_from='.$category['deadline_from'];
                }

                $this->assertSame(
                    $category['count'],
                    $this->worksheetTotal($query),
                    "deadline {$category['key']} filter {$filter}",
                );
            }
        }
    }

    public function test_queue_counts_match_worksheet_under_shared_dimension_filters(): void
    {
        $filters = [
            '',
            '&apps[]=app:2',
            '&types[]=Carousel',
            '&pic_ids[]='.$this->bima->id,
            '&division_ids[]='.$this->marketing->id,
            '&apps[]=app:1&types[]=Video&pic_ids[]='.$this->ayu->id.'&division_ids[]='.$this->creative->id,
        ];

        foreach ($filters as $filter) {
            $groups = $this->getJson('/api/creative-desk/dashboard/production-queue?month=2026-12'.$filter)
                ->assertOk()->json('data.groups');

            foreach ($groups as $group) {
                $this->assertSame(
                    $group['count'],
                    $this->worksheetTotal('queue_group='.$group['key'].'&month=2026-12'.$filter),
                    "queue {$group['key']} filter {$filter}",
                );
            }
        }
    }

    public function test_completed_contribution_matches_posted_worksheet_rows_for_pic_and_division(): void
    {
        $items = $this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')
            ->assertOk()->json('data.items');

        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            if ($item['completed_count'] === 0) {
                continue;
            }

            // pic_metric belum didukung backend Worksheet, jadi completed dicocokkan lewat
            // filter Posted + PIC + divisi. Periode Worksheet tanpa deadline/queue_group
            // memakai created_date, fixture menyamakan created_date dan upload_date.
            $query = 'month=2026-12&statuses[]=creative:7'
                .'&pic_ids[]='.$item['account_id']
                .'&division_ids[]='.$item['division']['id'];

            $this->assertSame($item['completed_count'], $this->worksheetTotal($query));
        }
    }

    public function test_assigned_contribution_keeps_past_pic_while_worksheet_filters_current_pic(): void
    {
        $content = Content::where('title', 'Reassign')->firstOrFail();
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->marketing->id,
                'pic_account_id' => $this->citra->id,
            ])->assertOk();
        $this->actingAs($this->actor)
            ->patchJson("/api/creative-desk/contents/{$content->id}/pic", [
                'pic_division_id' => $this->creative->id,
                'pic_account_id' => $this->bima->id,
            ])->assertOk();

        $items = collect($this->getJson('/api/creative-desk/dashboard/pic-contributions?month=2026-12')
            ->assertOk()->json('data.items'));

        // Riwayat penugasan tetap mengkreditkan Citra, Worksheet pic_ids hanya melihat PIC saat ini.
        // Kesetaraan drilldown assigned menunggu pic_metric di backend Worksheet.
        $this->assertSame(1, $items->where('account_id', $this->citra->id)->sum('assigned_count'));
        $this->assertSame(0, $this->worksheetTotal('month=2026-12&pic_ids[]='.$this->citra->id.'&types[]=Singlepost'));
        $this->assertSame(1, $this->worksheetTotal('month=2026-12&pic_ids[]='.$this->bima->id.'&types[]=Singlepost'));
    }

    private function seedContents(): void
    {
        $rows = [
            // title, upload_date, status, pic, division, app, type, extra
            ['Overdue Ayu', '2026-12-05', 'creative:1', $this->ayu, $this->creative, 'app:1', 'Video', []],
            ['Overdue Bima', '2026-11-25', 'creative:3', $this->bima, $this->creative, 'app:1', 'Video', []],
            ['Overdue Posted', '2026-12-06', 'creative:7', $this->ayu, $this->creative, 'app:1', 'Video', ['published_date' => '2026-12-06']],
            ['Overdue Arsip', '2026-12-04', 'creative:1', $this->ayu, $this->creative, 'app:1', 'Video', ['archived' => true]],
            ['Hari Ini', '2026-12-10', 'creative:3', $this->bima, $this->creative, 'app:2', 'Carousel', []],
            ['Upcoming Citra', '2026-12-12', 'creative:5', $this->citra, $this->marketing, 'app:1', 'Video', []],
            ['Upcoming Jauh', '2026-12-20', 'creative:1', $this->ayu, $this->creative, 'app:1', 'Video', []],
            ['Antre QC', '2026-12-15', 'creative:4', $this->bima, $this->creative, 'app:2', 'Carousel', []],
            ['Siap Upload', '2026-12-16', 'creative:6', $this->citra, $this->marketing, 'app:1', 'Video', []],
            ['Posted Ayu', '2026-12-08', 'creative:7', $this->ayu, $this->creative, 'app:1', 'Video', ['published_date' => '2026-12-08']],
            ['Posted Citra', '2026-12-09', 'creative:7', $this->citra, $this->marketing, 'app:2', 'Carousel', ['published_date' => '2026-12-09']],
            ['Reassign', '2026-12-18', 'creative:2', $this->ayu, $this->creative, 'app:1', 'Singlepost', []],
        ];

        foreach ($rows as [$title, $uploadDate, $status, $pic, $division, $app, $type, $extra]) {
            Content::factory()->create([
                'title' => $title,
                'created_date' => $uploadDate,
                'upload_date' => $uploadDate,
                'production_status' => $status,
                'pic_account_id' => $pic->id,
                'pic_division_id' => $division->id,
                'app' => $app,
                'type' => $type,
                ...$extra,
            ]);
        }
    }

    private function worksheetTotal(string $query): int
    {
        return $this->actingAs($this->actor)
            ->getJson('/api/creative-desk/contents?per_page=100&'.$query)
            ->assertOk()
            ->json('meta.total');
    }

    private function account(string $fullname, string $username, Division $division): Account
    {
        return Account::create([
            'role_id' => (int) Role::where('code_role', Role::EMPLOYEE)->value('id'),
            'division_id' => $division->id,
            'fullname' => $fullname,
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }
}
