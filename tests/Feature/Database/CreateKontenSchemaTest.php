<?php

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\PlatformSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CreateKontenSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Account $marketingAccount;

    private Account $creativeAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CreativeDeskOptionSeeder::class,
            PlatformSeeder::class,
        ]);

        $staffRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');
        $marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->marketingAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $marketing->id,
            'fullname' => 'Nadia Marketing',
            'username' => 'nadia.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->creativeAccount = Account::create([
            'role_id' => $staffRoleId,
            'division_id' => $creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_all_eight_create_konten_tables_and_required_columns_exist_without_separate_users_table(): void
    {
        $this->assertFalse(Schema::hasTable('users'));

        $expected = [
            'options' => ['id', 'key', 'label', 'semantic', 'sort', 'archived', 'category', 'created_at', 'updated_at'],
            'contents' => [
                'id', 'title', 'platform_id', 'type', 'type_no', 'created_date', 'upload_date', 'production_start_date',
                'talent_status', 'talent_name', 'production_status', 'priority',
                'link', 'notes', 'sheet', 'marketing_user_id', 'pic_account_id', 'pic_division_id',
                'script_ready_at', 'talent_done_at', 'production_done_at', 'link_at',
                'published_url', 'published_date', 'published_by', 'archived', 'revision', 'created_at', 'updated_at',
            ],
            'events' => ['id', 'content_id', 'user_id', 'field', 'from_value', 'to_value', 'at'],
            'calendar_plans' => ['platform_id', 'type', 'date', 'amount', 'color', 'created_at', 'updated_at'],
            'kpis' => ['id', 'user_id', 'kpi_type', 'platform_id', 'type', 'work_date', 'upload_date', 'amount', 'created_at', 'updated_at'],
            'user_apps' => ['user_id', 'platform_id'],
            'footage' => ['id', 'content_id', 'platform_id', 'type', 'kind', 'title', 'url', 'file_path', 'mime', 'size', 'uploaded_by', 'created_at', 'updated_at'],
            'drive_folders' => ['platform_id', 'type', 'url', 'created_at', 'updated_at'],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
            $actual = Schema::getColumnListing($table);
            foreach ($columns as $column) {
                $this->assertContains($column, $actual, "Missing column {$table}.{$column}");
            }
        }

        $this->assertFalse(Schema::hasColumn('contents', 'creative_done_at'));
    }

    public function test_production_done_at_rename_migration_preserves_existing_timestamp_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_07_100000_rename_creative_done_at_to_production_done_at_on_contents_table.php');

        $migration->down();
        $this->assertTrue(Schema::hasColumn('contents', 'creative_done_at'));
        $this->assertFalse(Schema::hasColumn('contents', 'production_done_at'));

        $contentId = $this->insertContent([
            'creative_done_at' => '2026-12-03 14:15:00',
        ]);

        $migration->up();
        $this->assertTrue(Schema::hasColumn('contents', 'production_done_at'));
        $this->assertFalse(Schema::hasColumn('contents', 'creative_done_at'));
        $this->assertSame(
            '2026-12-03 14:15:00',
            DB::table('contents')->where('id', $contentId)->value('production_done_at'),
        );
    }

    public function test_production_status_rename_migration_preserves_values_and_event_field_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_10_110000_rename_creative_status_to_production_status_on_contents_table.php');

        $contentId = $this->insertContent(['production_status' => 'creative:3']);
        DB::table('events')->insert([
            'content_id' => $contentId,
            'user_id' => $this->creativeAccount->id,
            'field' => 'production_status',
            'from_value' => 'creative:1',
            'to_value' => 'creative:3',
            'at' => '2026-12-09 10:00:00',
        ]);

        $migration->down();
        $this->assertTrue(Schema::hasColumn('contents', 'creative_status'));
        $this->assertFalse(Schema::hasColumn('contents', 'production_status'));
        $this->assertTrue(Schema::hasIndex('contents', 'contents_creative_status_archived_index'));
        $this->assertSame('creative:3', DB::table('contents')->where('id', $contentId)->value('creative_status'));
        $this->assertSame(1, DB::table('events')->where('field', 'creative_status')->count());

        $migration->up();
        $this->assertTrue(Schema::hasColumn('contents', 'production_status'));
        $this->assertFalse(Schema::hasColumn('contents', 'creative_status'));
        $this->assertTrue(Schema::hasIndex('contents', 'contents_production_status_archived_index'));
        $this->assertSame('creative:3', DB::table('contents')->where('id', $contentId)->value('production_status'));
        $this->assertSame(0, DB::table('events')->where('field', 'creative_status')->count());
        $this->assertSame(1, DB::table('events')->where('field', 'production_status')->count());
    }

    public function test_pic_required_migration_refuses_null_pic_rows_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_10_120000_make_pic_columns_required_on_contents_table.php');

        $this->assertThrows(fn () => $this->insertContent(['pic_account_id' => null]), QueryException::class);
        $this->assertThrows(fn () => $this->insertContent(['pic_division_id' => null]), QueryException::class);

        $migration->down();
        $nullPicId = $this->insertContent(['pic_account_id' => null, 'pic_division_id' => null]);

        $this->assertThrows(fn () => $migration->up(), RuntimeException::class, '1 konten belum memiliki pic_account_id atau pic_division_id');
        $this->assertSame(1, DB::table('contents')->where('id', $nullPicId)->count());

        DB::table('contents')->where('id', $nullPicId)->update([
            'pic_account_id' => $this->creativeAccount->id,
            'pic_division_id' => $this->creativeAccount->division_id,
        ]);
        $migration->up();

        $this->assertThrows(fn () => $this->insertContent(['pic_account_id' => null]), QueryException::class);
    }

    public function test_option_seeder_populates_all_five_keys_and_is_idempotent(): void
    {
        $this->assertSame(10, DB::table('options')->where('key', 'app')->count());
        $this->assertSame(2, DB::table('options')->where('key', 'talentName')->count());
        $this->assertSame(5, DB::table('options')->where('key', 'talent')->count());
        $this->assertSame(7, DB::table('options')->where('key', 'creative')->count());
        $this->assertSame(3, DB::table('options')->where('key', 'priority')->count());

        DB::table('options')->where('id', 'app:1')->update(['label' => 'JadiASN Custom']);
        $this->seed(CreativeDeskOptionSeeder::class);

        $this->assertSame(27, DB::table('options')->count());
        $this->assertSame('JadiASN Custom', DB::table('options')->where('id', 'app:1')->value('label'));
    }

    public function test_contents_allows_nullable_upload_date_and_enforces_unique_type_no(): void
    {
        $id1 = $this->insertContent(['type' => 'Video', 'type_no' => 1, 'upload_date' => null]);
        $id2 = $this->insertContent(['type' => 'Carousel', 'type_no' => 1, 'upload_date' => '2026-11-30']);

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2);
        $this->assertNull(DB::table('contents')->where('id', $id1)->value('upload_date'));

        $this->expectException(QueryException::class);
        $this->insertContent(['type' => 'Video', 'type_no' => 1]);
    }

    public function test_enforces_unique_kpi_grain_and_composite_primary_keys(): void
    {
        $platformId = (int) Platform::where('slug', 'jadiasn')->value('id');

        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'platform_id' => $platformId,
            'type' => 'Video',
            'work_date' => '2026-11-25',
            'upload_date' => '2026-11-26',
            'amount' => 3,
        ]);

        // Same staff and slot with a different kpi_type is allowed.
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'marketing',
            'platform_id' => $platformId,
            'type' => 'Video',
            'work_date' => '2026-11-25',
            'upload_date' => '2026-11-26',
            'amount' => 2,
        ]);

        try {
            DB::table('kpis')->insert([
                'user_id' => $this->creativeAccount->id,
                'kpi_type' => 'creative',
                'platform_id' => $platformId,
                'type' => 'Video',
                'work_date' => '2026-11-25',
                'upload_date' => '2026-11-27',
                'amount' => 5,
            ]);
            $this->fail('Duplicate KPI grain must fail');
        } catch (QueryException) {
            $this->assertSame(2, DB::table('kpis')->count());
        }

        DB::table('calendar_plans')->insert([
            'platform_id' => $platformId,
            'type' => 'Video',
            'date' => '2026-11-25',
            'amount' => 4,
            'color' => '#3A5A40',
        ]);

        $this->expectException(QueryException::class);
        DB::table('calendar_plans')->insert([
            'platform_id' => $platformId,
            'type' => 'Video',
            'date' => '2026-11-25',
            'amount' => 6,
        ]);
    }

    public function test_foreign_keys_restrict_deleting_referenced_accounts_and_options_and_nullify_footage_content(): void
    {
        $contentId = $this->insertContent([
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->creativeAccount->id,
        ]);

        $platformId = (int) Platform::where('slug', 'jadiasn')->value('id');

        $footageId = DB::table('footage')->insertGetId([
            'content_id' => $contentId,
            'platform_id' => $platformId,
            'type' => 'Video',
            'kind' => 'link',
            'title' => 'Raw Footage',
            'url' => 'https://drive.google.com/example',
            'uploaded_by' => $this->creativeAccount->id,
        ]);

        // Deleting an account referenced by contents must be blocked (ON DELETE RESTRICT).
        try {
            DB::table('accounts')->where('id', $this->creativeAccount->id)->delete();
            $this->fail('Deleting referenced PIC account must fail');
        } catch (QueryException) {
            $this->assertDatabaseHas('accounts', ['id' => $this->creativeAccount->id]);
        }

        // Deleting a platform referenced by contents must be blocked (ON DELETE RESTRICT).
        $platformId = (int) DB::table('contents')->where('id', $contentId)->value('platform_id');
        try {
            DB::table('platforms')->where('id', $platformId)->delete();
            $this->fail('Deleting referenced platform must fail');
        } catch (QueryException) {
            $this->assertDatabaseHas('platforms', ['id' => $platformId]);
        }

        // Deleting content without events sets footage.content_id to NULL while keeping the footage row.
        DB::table('contents')->where('id', $contentId)->delete();
        $this->assertNull(DB::table('footage')->where('id', $footageId)->value('content_id'));
    }

    public function test_platform_id_migration_maps_existing_apps_refuses_unmapped_rows_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_21_000001_migrate_contents_app_to_platform_id.php');

        $migration->down();
        $this->assertTrue(Schema::hasColumn('contents', 'app'));
        $this->assertFalse(Schema::hasColumn('contents', 'platform_id'));

        DB::table('options')->insert([
            'id' => 'app:99',
            'key' => 'app',
            'label' => 'App Khusus',
            'semantic' => '',
            'sort' => 99,
            'archived' => false,
            'category' => 'App Khusus',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mappedId = $this->insertLegacyAppContent('app:1');
        $spacedId = $this->insertLegacyAppContent('app:10');
        $unmappedId = $this->insertLegacyAppContent('app:99');

        try {
            $migration->up();
            $this->fail('Expected RuntimeException for unmapped legacy app.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("#{$unmappedId}", $e->getMessage());
            $this->assertStringContainsString('app:99', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('contents', 'app'));

        $customPlatformId = Platform::create(['slug' => 'appkhusus', 'name' => 'App Khusus'])->id;
        $migration->up();

        $this->assertFalse(Schema::hasColumn('contents', 'app'));
        $this->assertTrue(Schema::hasColumn('contents', 'platform_id'));
        $this->assertSame((int) Platform::where('slug', 'jadiasn')->value('id'), (int) DB::table('contents')->where('id', $mappedId)->value('platform_id'));
        $this->assertSame((int) Platform::where('slug', 'toeflacademy')->value('id'), (int) DB::table('contents')->where('id', $spacedId)->value('platform_id'));
        $this->assertSame((int) $customPlatformId, (int) DB::table('contents')->where('id', $unmappedId)->value('platform_id'));
    }

    public function test_targets_and_auxiliary_platform_id_migration_maps_and_rolls_back_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');

        $migration->down();
        foreach (['calendar_plans', 'calendar_plan_divisions', 'kpis', 'user_apps', 'footage', 'drive_folders'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'app'), "Expected {$table}.app after down");
            $this->assertFalse(Schema::hasColumn($table, 'platform_id'), "Unexpected {$table}.platform_id after down");
        }

        DB::table('options')->insert([
            'id' => 'app:99',
            'key' => 'app',
            'label' => 'App Target Khusus',
            'semantic' => '',
            'sort' => 99,
            'archived' => false,
            'category' => 'App Target Khusus',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-01',
            'amount' => 4,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'app' => 'app:99',
            'type' => 'Video',
            'work_date' => '2026-12-01',
            'upload_date' => '2026-12-01',
            'amount' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_apps')->insert(['user_id' => $this->creativeAccount->id, 'app' => 'app:1']);

        try {
            $migration->up();
            $this->fail('Expected RuntimeException for unmapped legacy app on kpis.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('kpis', $e->getMessage());
            $this->assertStringContainsString('app:99', $e->getMessage());
            $this->assertTrue(Schema::hasColumn('calendar_plans', 'app'));
            $this->assertFalse(Schema::hasColumn('calendar_plans', 'platform_id'));
        }

        $customPlatformId = Platform::create(['slug' => 'apptargetkhusus', 'name' => 'App Target Khusus'])->id;
        $migration->up();

        $jadiasnId = (int) Platform::where('slug', 'jadiasn')->value('id');
        foreach (['calendar_plans', 'calendar_plan_divisions', 'kpis', 'user_apps', 'footage', 'drive_folders'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'app'), "Unexpected {$table}.app after up");
            $this->assertTrue(Schema::hasColumn($table, 'platform_id'), "Missing {$table}.platform_id after up");
        }
        $this->assertSame($jadiasnId, (int) DB::table('calendar_plans')->where('date', '2026-12-01')->value('platform_id'));
        $this->assertSame((int) $customPlatformId, (int) DB::table('kpis')->where('user_id', $this->creativeAccount->id)->value('platform_id'));
        $this->assertSame($jadiasnId, (int) DB::table('user_apps')->where('user_id', $this->creativeAccount->id)->value('platform_id'));
    }

    public function test_migrations_prefer_exact_platform_match_over_normalized_collision_with_lower_id(): void
    {
        $contentsMigration = require database_path('migrations/2026_12_21_000001_migrate_contents_app_to_platform_id.php');
        $targetsMigration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');

        $targetsMigration->down();
        $contentsMigration->down();
        DB::table('platforms')->delete();

        $collidingLowerId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'jadi-asn',
            'name' => 'Jadi ASN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $exactPlatformId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'jadiasn',
            'name' => 'JADIASN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertLessThan($exactPlatformId, $collidingLowerId);

        $contentId = $this->insertLegacyAppContent('app:1');
        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => 4,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('calendar_plan_divisions')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'division_id' => $this->creativeAccount->division_id,
            'amount' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'upload_date' => '2026-12-10',
            'amount' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $contentsMigration->up();
        $targetsMigration->up();

        $this->assertSame($exactPlatformId, (int) DB::table('contents')->where('id', $contentId)->value('platform_id'));
        $this->assertSame($exactPlatformId, (int) DB::table('calendar_plans')->where('date', '2026-12-10')->value('platform_id'));
        $this->assertSame($exactPlatformId, (int) DB::table('calendar_plan_divisions')->where('date', '2026-12-10')->value('platform_id'));
        $this->assertSame($exactPlatformId, (int) DB::table('kpis')->where('user_id', $this->creativeAccount->id)->value('platform_id'));
    }

    public function test_migrations_stop_with_clear_error_on_ambiguous_exact_name_vs_slug_collision(): void
    {
        $contentsMigration = require database_path('migrations/2026_12_21_000001_migrate_contents_app_to_platform_id.php');
        $targetsMigration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');

        $targetsMigration->down();
        $contentsMigration->down();
        DB::table('platforms')->delete();

        $cerebrumId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'cerebrum',
            'name' => 'CEREBRUM',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $slugMatchId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'jadiasn',
            'name' => 'Platform Lama',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $nameMatchId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'platform-baru',
            'name' => 'JadiASN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertGreaterThan(0, $cerebrumId);

        $contentId = $this->insertLegacyAppContent('app:1');
        DB::table('calendar_plans')->insert([
            'app' => 'app:8',
            'type' => 'Video',
            'date' => '2026-12-11',
            'amount' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-11',
            'upload_date' => '2026-12-11',
            'amount' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $contentsMigration->up();
            $this->fail('Expected RuntimeException for ambiguous slug-vs-name collision on contents.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ambigu', strtolower($e->getMessage()));
            $this->assertStringContainsString("#{$slugMatchId}", $e->getMessage());
            $this->assertStringContainsString("#{$nameMatchId}", $e->getMessage());
            $this->assertStringContainsString("#{$contentId}", $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('contents', 'app'));
        $this->assertFalse(Schema::hasColumn('contents', 'platform_id'));

        try {
            $targetsMigration->up();
            $this->fail('Expected RuntimeException for ambiguous slug-vs-name collision on kpis.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ambigu', strtolower($e->getMessage()));
            $this->assertStringContainsString('kpis', $e->getMessage());
            $this->assertStringContainsString('app:1', $e->getMessage());
            $this->assertStringContainsString("#{$slugMatchId}", $e->getMessage());
            $this->assertStringContainsString("#{$nameMatchId}", $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('calendar_plans', 'app'));
        $this->assertFalse(Schema::hasColumn('calendar_plans', 'platform_id'));
        $this->assertTrue(Schema::hasColumn('kpis', 'app'));
        $this->assertFalse(Schema::hasColumn('kpis', 'platform_id'));
    }

    public function test_migrations_stop_on_ambiguous_normalized_collision_and_option_label_category_conflict(): void
    {
        $contentsMigration = require database_path('migrations/2026_12_21_000001_migrate_contents_app_to_platform_id.php');
        $targetsMigration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');

        $targetsMigration->down();
        $contentsMigration->down();
        DB::table('platforms')->delete();

        $firstToeflId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'toefl-a',
            'name' => 'TOEFL-Academy',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondToeflId = (int) DB::table('platforms')->insertGetId([
            'slug' => 'toefl-b',
            'name' => 'TOEFL_Academy',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Platform::create(['slug' => 'cerebrum', 'name' => 'CEREBRUM']);
        Platform::create(['slug' => 'jadiasn', 'name' => 'JADIASN']);

        $this->insertLegacyAppContent('app:10');

        try {
            $contentsMigration->up();
            $this->fail('Expected RuntimeException for ambiguous normalized collision on TOEFL Academy.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ambigu', strtolower($e->getMessage()));
            $this->assertStringContainsString("#{$firstToeflId}", $e->getMessage());
            $this->assertStringContainsString("#{$secondToeflId}", $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('contents', 'app'));

        // Option label points to CEREBRUM while category points to JADIASN -> ambiguous, must stop before altering tables.
        DB::table('options')->where('id', 'app:1')->update(['label' => 'Cerebrum']);
        DB::table('calendar_plans')->insert([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-12',
            'amount' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $targetsMigration->up();
            $this->fail('Expected RuntimeException when option label and category map to different platforms.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ambigu', strtolower($e->getMessage()));
            $this->assertStringContainsString('calendar_plans', $e->getMessage());
            $this->assertStringContainsString('app:1', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('calendar_plans', 'app'));
        $this->assertFalse(Schema::hasColumn('calendar_plans', 'platform_id'));
    }

    public function test_migrations_never_match_synthetic_app_id_and_abort_before_ddl_on_duplicate_target_grain(): void
    {
        $contentsMigration = require database_path('migrations/2026_12_21_000001_migrate_contents_app_to_platform_id.php');
        $targetsMigration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');

        $targetsMigration->down();
        $contentsMigration->down();
        DB::table('platforms')->delete();

        // Only unrelated platform "App 1" exists; option app:1 ("JadiASN") must NOT match "App 1" via synthetic ID.
        Platform::create(['slug' => 'app1', 'name' => 'App 1']);
        $this->insertLegacyAppContent('app:1');

        try {
            $contentsMigration->up();
            $this->fail('Expected RuntimeException so synthetic app:1 never matches platform named App 1.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('app:1', $e->getMessage());
            $this->assertStringContainsString('JadiASN', $e->getMessage());
        }

        // Now add JADIASN and test two distinct legacy apps pointing to JADIASN on the same calendar_plans slot.
        DB::table('contents')->delete();
        Platform::create(['slug' => 'jadiasn', 'name' => 'JADIASN']);
        DB::table('options')->insert([
            'id' => 'app:98',
            'key' => 'app',
            'label' => 'Jadi ASN Legacy',
            'semantic' => '',
            'sort' => 98,
            'archived' => false,
            'category' => 'JadiASN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('calendar_plans')->insert([
            ['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-20', 'amount' => 3],
            ['app' => 'app:98', 'type' => 'Video', 'date' => '2026-12-20', 'amount' => 4],
        ]);

        try {
            $targetsMigration->up();
            $this->fail('Expected RuntimeException on duplicate composite grain after platform_id mapping.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('calendar_plans', $e->getMessage());
            $this->assertStringContainsString('app:1', $e->getMessage());
            $this->assertStringContainsString('app:98', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('calendar_plans', 'app'));
        $this->assertFalse(Schema::hasColumn('calendar_plans', 'platform_id'));
    }

    public function test_contents_migration_aborts_before_dropping_app_when_companion_target_table_fails_preflight(): void
    {
        $contentsMigration = require database_path('migrations/2026_12_21_000001_migrate_contents_app_to_platform_id.php');
        $targetsMigration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');

        $targetsMigration->down();
        $contentsMigration->down();

        DB::table('options')->insert([
            'id' => 'app:97',
            'key' => 'app',
            'label' => 'Platform Belum Ada',
            'semantic' => '',
            'sort' => 97,
            'archived' => false,
            'category' => 'Platform Belum Ada',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // contents row is valid (app:1 -> JADIASN), while kpis has an unmapped app:97.
        $this->insertLegacyAppContent('app:1');
        DB::table('kpis')->insert([
            'user_id' => $this->creativeAccount->id,
            'kpi_type' => 'creative',
            'app' => 'app:97',
            'type' => 'Video',
            'work_date' => '2026-12-22',
            'upload_date' => '2026-12-22',
            'amount' => 3,
        ]);

        try {
            $contentsMigration->up();
            $this->fail('Expected 000001 to stop before modifying contents when 000002 companion table kpis fails pre-flight.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('kpis', $e->getMessage());
            $this->assertStringContainsString('app:97', $e->getMessage());
        }

        // contents.app must remain intact because 000001 stopped before altering schema.
        $this->assertTrue(Schema::hasColumn('contents', 'app'));
        $this->assertFalse(Schema::hasColumn('contents', 'platform_id'));
        $this->assertTrue(Schema::hasColumn('kpis', 'app'));
        $this->assertFalse(Schema::hasColumn('kpis', 'platform_id'));
    }

    public function test_kpis_restrict_physical_account_delete_instead_of_cascading(): void
    {
        DB::table('kpis')->insert([
            'user_id' => $this->marketingAccount->id,
            'kpi_type' => 'marketing',
            'platform_id' => (int) Platform::where('slug', 'jadiasn')->value('id'),
            'type' => 'Carousel',
            'work_date' => '2026-11-25',
            'upload_date' => '2026-11-28',
            'amount' => 2,
        ]);

        $this->expectException(QueryException::class);
        DB::table('accounts')->where('id', $this->marketingAccount->id)->delete();
    }

    public function test_kpi_type_migration_rolls_back_and_reapplies_cleanly(): void
    {
        $platformMigration = require database_path('migrations/2026_12_21_000002_migrate_creative_desk_targets_and_kpis_to_platform_id.php');
        $migration = require database_path('migrations/2026_12_01_100000_add_kpi_type_to_kpis_table.php');

        $platformMigration->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('kpis', 'kpi_type'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('kpis', 'kpi_type'));

        DB::table('kpis')->insert([
            'user_id' => $this->marketingAccount->id,
            'kpi_type' => 'marketing',
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-11-10',
            'upload_date' => '2026-11-12',
            'amount' => 10,
        ]);

        $platformMigration->up();
        $this->assertSame(
            'marketing',
            DB::table('kpis')->where('user_id', $this->marketingAccount->id)->value('kpi_type'),
        );
    }

    public function test_deactivating_an_account_preserves_historical_content_pic_reference(): void
    {
        $contentId = $this->insertContent(['pic_account_id' => $this->creativeAccount->id]);

        $this->creativeAccount->update(['is_active' => false]);

        $this->assertDatabaseHas('contents', [
            'id' => $contentId,
            'pic_account_id' => $this->creativeAccount->id,
        ]);
        $this->assertFalse($this->creativeAccount->fresh()->is_active);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        return DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Uji',
            'platform_id' => Platform::firstOrCreate(['slug' => 'jadiasn'], ['name' => 'JADIASN'])->id,
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-11-28',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->creativeAccount->id,
            'pic_division_id' => $this->creativeAccount->division_id,
            'archived' => false,
            'revision' => 1,
        ], $overrides));
    }

    private function insertLegacyAppContent(string $appId): int
    {
        return DB::table('contents')->insertGetId([
            'title' => 'Konten Legacy '.$appId,
            'app' => $appId,
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-11-28',
            'talent_status' => 'talent:1',
            'talent_name' => 'talentName:1',
            'production_status' => 'creative:1',
            'priority' => 'priority:1',
            'marketing_user_id' => $this->marketingAccount->id,
            'pic_account_id' => $this->creativeAccount->id,
            'pic_division_id' => $this->creativeAccount->division_id,
            'archived' => false,
            'revision' => 1,
        ]);
    }
}
