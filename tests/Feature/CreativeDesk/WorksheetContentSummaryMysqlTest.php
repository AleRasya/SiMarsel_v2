<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Verifies Worksheet summary canonicalization against MySQL's case-insensitive collation
 * when historical rows contain non-canonical option ID casing (for example CREATIVE:7 or TALENT:1).
 */
class WorksheetContentSummaryMysqlTest extends TestCase
{
    use RefreshDatabase;

    private const LIST_ENDPOINT = '/api/creative-desk/contents';

    private const SUMMARY_ENDPOINT = '/api/creative-desk/contents/summary';

    private Account $user;

    private Division $creativeDivision;

    private int $nextTypeNo = 1;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL: test ini menguji collation case-insensitive pada ID opsi yang tidak ada di SQLite.');
        }

        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
        ]);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->user = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creativeDivision->id,
            'fullname' => 'Nadia Creative',
            'username' => 'nadia.mysql',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_uppercase_posted_status_is_counted_once_as_posted_and_not_overdue(): void
    {
        $this->insertRawContent([
            'title' => 'Posted Uppercase Kemarin',
            'production_status' => 'CREATIVE:7',
            'upload_date' => '2026-12-09',
        ]);

        $data = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['total']);
        $this->assertSame(1, $data['posted']);
        $this->assertSame(0, $data['in_progress']);
        $this->assertSame(0, $data['revision']);
        $this->assertSame(0, $data['overdue']);
        $this->assertSame(0, $data['no_deadline']);

        $byProd = collect($data['by_production_status'])->keyBy('id');
        $this->assertTrue($byProd->has('creative:7'));
        $this->assertFalse($byProd->has('CREATIVE:7'));
        $this->assertSame(1, $byProd['creative:7']['count']);
        $this->assertSame($data['total'], array_sum(array_column($data['by_production_status'], 'count')));
    }

    public function test_mixed_case_posted_rows_merge_into_single_canonical_bucket(): void
    {
        $this->insertRawContent([
            'title' => 'Posted Kanonis',
            'production_status' => 'creative:7',
            'upload_date' => '2026-12-08',
        ]);
        $this->insertRawContent([
            'title' => 'Posted Huruf Besar',
            'production_status' => 'CREATIVE:7',
            'upload_date' => '2026-12-09',
        ]);

        $data = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $data['total']);
        $this->assertSame(2, $data['posted']);
        $this->assertSame(0, $data['in_progress']);
        $this->assertSame(0, $data['overdue']);

        $byProd = collect($data['by_production_status'])->keyBy('id');
        $this->assertFalse($byProd->has('CREATIVE:7'));
        $this->assertSame(2, $byProd['creative:7']['count']);
        $this->assertSame($data['total'], array_sum(array_column($data['by_production_status'], 'count')));
    }

    public function test_uppercase_non_posted_and_talent_status_use_canonical_ids(): void
    {
        $this->insertRawContent([
            'title' => 'Script Uppercase Overdue',
            'production_status' => 'CREATIVE:1',
            'talent_status' => 'TALENT:1',
            'upload_date' => '2026-12-09',
        ]);

        $data = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['total']);
        $this->assertSame(1, $data['in_progress']);
        $this->assertSame(0, $data['posted']);
        $this->assertSame(1, $data['overdue']);
        $this->assertSame(0, $data['talent_unassigned']);

        $byProd = collect($data['by_production_status'])->keyBy('id');
        $this->assertFalse($byProd->has('CREATIVE:1'));
        $this->assertSame(1, $byProd['creative:1']['count']);

        $byTalent = collect($data['by_talent_status'])->keyBy('id');
        $this->assertFalse($byTalent->has('TALENT:1'));
        $this->assertSame(1, $byTalent['talent:1']['count']);
        $this->assertSame(
            $data['total'],
            array_sum(array_column($data['by_talent_status'], 'count')) + $data['talent_unassigned'],
        );
    }

    public function test_summary_overdue_and_no_deadline_match_filtered_contents_list_with_case_variants(): void
    {
        $this->insertRawContent([
            'title' => 'Posted Uppercase Kemarin',
            'production_status' => 'CREATIVE:7',
            'upload_date' => '2026-12-09',
        ]);
        $this->insertRawContent([
            'title' => 'Posted Uppercase Tanpa Deadline',
            'production_status' => 'CREATIVE:7',
            'upload_date' => null,
        ]);
        $this->insertRawContent([
            'title' => 'Posted Kanonis Kemarin',
            'production_status' => 'creative:7',
            'upload_date' => '2026-12-08',
        ]);
        $this->insertRawContent([
            'title' => 'Script Uppercase Kemarin',
            'production_status' => 'CREATIVE:1',
            'upload_date' => '2026-12-09',
        ]);
        $this->insertRawContent([
            'title' => 'Execution Uppercase Tanpa Deadline',
            'production_status' => 'CREATIVE:2',
            'upload_date' => null,
        ]);

        $summary = $this->actingAs($this->user)
            ->getJson(self::SUMMARY_ENDPOINT.'?month=2026-12')
            ->assertOk()
            ->json('data');

        $overdueListTotal = $this->actingAs($this->user)
            ->getJson(self::LIST_ENDPOINT.'?deadline=overdue&date_to=2026-12-10')
            ->assertOk()
            ->json('meta.total');

        $noDeadlineListTotal = $this->actingAs($this->user)
            ->getJson(self::LIST_ENDPOINT.'?month=2026-12&deadline=none')
            ->assertOk()
            ->json('meta.total');

        $this->assertSame(1, $overdueListTotal);
        $this->assertSame($overdueListTotal, $summary['overdue']);
        $this->assertSame(1, $noDeadlineListTotal);
        $this->assertSame($noDeadlineListTotal, $summary['no_deadline']);
        $this->assertSame(3, $summary['posted']);
        $this->assertSame(2, $summary['in_progress']);
    }

    /**
     * Insert directly via query builder to bypass API validators and emulate legacy F-11 rows.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function insertRawContent(array $overrides = []): void
    {
        $now = now();
        $platformId = Platform::firstOrCreate(['slug' => 'jadiasn'], ['name' => 'JADIASN'])->id;

        DB::table('contents')->insert([
            'title' => 'Konten Uji MySQL',
            'platform_id' => $platformId,
            'type' => 'Video',
            'type_no' => $this->nextTypeNo++,
            'created_date' => '2026-12-05',
            'upload_date' => null,
            'production_status' => 'creative:1',
            'talent_status' => null,
            'talent_name' => null,
            'priority' => 'priority:1',
            'pic_account_id' => $this->user->id,
            'pic_division_id' => $this->creativeDivision->id,
            'archived' => false,
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
            ...$overrides,
        ]);
    }
}
