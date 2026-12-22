<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Option;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Data Talent (options key talentName): every logged-in account lists, Admin, Manager, and a Marketing/Creative
 * Supervisor add, rename, and archive; Create Konten only assigns active talents and keeps archived ones on contents.
 */
class TalentManagementTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/creative-desk/talents';

    private const FORBIDDEN = 'Hanya Admin, Manager, atau Supervisor Marketing/Creative yang dapat melakukan tindakan ini.';

    private Division $marketing;

    private Division $creative;

    private Account $supervisor;

    private Account $staff;

    protected function setUp(): void
    {
        parent::setUp();

        // Seeds talentName:1 "Talent 1" and talentName:2 "Talent 2" plus the other option keys.
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);

        $this->marketing = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->creative = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->supervisor = $this->account('spv.mkt', Role::SUPERVISOR, $this->marketing);
        $this->staff = $this->account('staff.mkt', Role::EMPLOYEE, $this->marketing);
    }

    private function account(string $username, string $role, ?Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division?->id,
            'fullname' => ucfirst($username),
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    private function contentFor(Account $pic, array $attributes = []): Content
    {
        return Content::factory()->create([
            'marketing_user_id' => $pic->id,
            'pic_account_id' => $pic->id,
            'pic_division_id' => $pic->division_id,
            ...$attributes,
        ]);
    }

    public function test_list_shows_only_active_talents_to_every_account_with_the_manage_flag(): void
    {
        Option::factory()->archived()->create(['id' => 'talentName:3', 'key' => 'talentName', 'label' => 'Talent Lama', 'sort' => 2]);

        $this->getJson(self::ENDPOINT)->assertUnauthorized();

        $this->actingAs($this->supervisor)
            ->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['id' => 'talentName:1', 'label' => 'Talent 1'],
                    ['id' => 'talentName:2', 'label' => 'Talent 2'],
                ],
                'meta' => ['can_manage' => true],
            ]);

        foreach ([$this->staff, $this->account('ops.spv', Role::SUPERVISOR, Division::create(['code_division' => 'OPS', 'name' => 'Ops']))] as $reader) {
            $this->actingAs($reader)
                ->getJson(self::ENDPOINT)
                ->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonPath('meta.can_manage', false);
        }
    }

    public function test_managers_add_rename_and_archive_and_create_konten_options_follow(): void
    {
        // An archived talent still holds its number, so a new one never reuses it.
        Option::factory()->archived()->create(['id' => 'talentName:7', 'key' => 'talentName', 'label' => 'Talent Lama', 'sort' => 5]);
        $managers = [
            $this->supervisor,
            $this->account('spv.crt', Role::SUPERVISOR, $this->creative),
            $this->account('manager', Role::MANAGER, null),
            $this->account('admin', Role::ADMIN, null),
        ];

        foreach ($managers as $i => $manager) {
            $number = 8 + $i;
            $this->actingAs($manager)
                ->postJson(self::ENDPOINT, ['label' => "  Talent Baru {$i}  "])
                ->assertCreated()
                ->assertExactJson(['data' => ['id' => "talentName:{$number}", 'label' => "Talent Baru {$i}"]]);

            $this->assertDatabaseHas('options', [
                'id' => "talentName:{$number}",
                'key' => 'talentName',
                'sort' => 6 + $i,
                'archived' => false,
            ]);
        }

        $this->actingAs($this->supervisor);
        $filterTalents = fn (): array => array_column($this->getJson('/api/creative-desk/dashboard/filters')->assertOk()->json('data.talents'), 'label', 'id');
        $this->assertSame('Talent Baru 0', $filterTalents()['talentName:8']);

        // Edit Data Talent; the id may arrive URL-encoded from the page.
        $this->patchJson(self::ENDPOINT.'/talentName%3A8', ['label' => 'Rina Putri'])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => 'talentName:8', 'label' => 'Rina Putri']]);
        $this->assertSame('Rina Putri', $filterTalents()['talentName:8']);

        // Hapus archives the row instead of deleting it.
        $this->deleteJson(self::ENDPOINT.'/talentName:8')
            ->assertOk()
            ->assertJsonPath('message', 'Data Talent berhasil dihapus.');
        $this->assertTrue(Option::findOrFail('talentName:8')->archived);
        $this->assertNotContains('talentName:8', array_column($this->getJson(self::ENDPOINT)->json('data'), 'id'));
        $this->assertArrayNotHasKey('talentName:8', $filterTalents());

        // An archived or unknown talent is gone for this API.
        $this->patchJson(self::ENDPOINT.'/talentName:8', ['label' => 'Lagi'])->assertNotFound();
        $this->deleteJson(self::ENDPOINT.'/talentName:8')->assertNotFound();
        $this->deleteJson(self::ENDPOINT.'/talentName:999')->assertNotFound();
        $this->assertSame('Rina Putri', Option::findOrFail('talentName:8')->label);
    }

    public function test_nama_talent_is_required_text_of_at_most_255_characters(): void
    {
        $this->actingAs($this->supervisor);

        foreach ([[], ['label' => ''], ['label' => '   '], ['label' => null]] as $payload) {
            $this->postJson(self::ENDPOINT, $payload)
                ->assertUnprocessable()
                ->assertJsonPath('errors.label.0', 'Nama Talent wajib diisi.');
        }
        $this->postJson(self::ENDPOINT, ['label' => ['Rina']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.label.0', 'Nama Talent harus berupa teks.');
        $this->postJson(self::ENDPOINT, ['label' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.label.0', 'Nama Talent maksimal 255 karakter.');
        $this->postJson(self::ENDPOINT, ['label' => str_repeat('a', 255)])->assertCreated();

        $this->patchJson(self::ENDPOINT.'/talentName:1', ['label' => '  '])
            ->assertUnprocessable()
            ->assertJsonPath('errors.label.0', 'Nama Talent wajib diisi.');
        $this->assertSame('Talent 1', Option::findOrFail('talentName:1')->label);
    }

    public function test_nama_talent_is_unique_among_active_talents(): void
    {
        $this->actingAs($this->supervisor);

        foreach (['Talent 1', ' talent 1 ', 'TALENT 1'] as $label) {
            $this->postJson(self::ENDPOINT, ['label' => $label])
                ->assertUnprocessable()
                ->assertJsonPath('errors.label.0', 'Nama Talent sudah ada.');
        }
        $this->patchJson(self::ENDPOINT.'/talentName:2', ['label' => 'talent 1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.label.0', 'Nama Talent sudah ada.');
        $this->assertSame('Talent 2', Option::findOrFail('talentName:2')->label);

        // Saving a talent under its own name, or a new casing of it, is not a duplicate.
        $this->patchJson(self::ENDPOINT.'/talentName:1', ['label' => 'TALENT 1'])->assertOk();

        // An archived name can be added again.
        $this->deleteJson(self::ENDPOINT.'/talentName:2')->assertOk();
        $this->postJson(self::ENDPOINT, ['label' => 'Talent 2'])->assertCreated();
    }

    public function test_other_roles_and_divisions_get_403_and_nothing_changes(): void
    {
        $ops = Division::create(['code_division' => 'OPS', 'name' => 'Ops']);
        $denied = [
            $this->staff,
            $this->account('frl.crt', Role::FREELANCE, $this->creative),
            $this->account('spv.ops', Role::SUPERVISOR, $ops),
            $this->account('staff.ops', Role::EMPLOYEE, $ops),
        ];

        foreach ($denied as $actor) {
            $this->actingAs($actor)->postJson(self::ENDPOINT, ['label' => 'Baru'])->assertForbidden()->assertExactJson(['message' => self::FORBIDDEN]);
            $this->actingAs($actor)->patchJson(self::ENDPOINT.'/talentName:1', ['label' => 'Ganti'])->assertForbidden()->assertExactJson(['message' => self::FORBIDDEN]);
            $this->actingAs($actor)->deleteJson(self::ENDPOINT.'/talentName:1')->assertForbidden()->assertExactJson(['message' => self::FORBIDDEN]);
        }

        $this->assertSame(2, Option::where('key', 'talentName')->count());
        $this->assertDatabaseHas('options', ['id' => 'talentName:1', 'label' => 'Talent 1', 'archived' => false]);
    }

    public function test_ids_of_other_option_keys_return_404_and_stay_unchanged(): void
    {
        $this->actingAs($this->supervisor);
        $before = Option::where('key', '!=', 'talentName')->orderBy('id')->get(['id', 'label', 'archived'])->toArray();

        foreach (['app:1', 'talent:1', 'creative:1', 'priority:1'] as $id) {
            $this->patchJson(self::ENDPOINT."/{$id}", ['label' => 'Diretas'])->assertNotFound();
            $this->deleteJson(self::ENDPOINT."/{$id}")->assertNotFound();
        }

        $this->assertSame($before, Option::where('key', '!=', 'talentName')->orderBy('id')->get(['id', 'label', 'archived'])->toArray());
    }

    public function test_an_archived_talent_cannot_be_assigned_but_stays_on_its_contents(): void
    {
        $this->actingAs($this->supervisor);
        $used = $this->contentFor($this->supervisor, ['talent_name' => 'talentName:1', 'talent_status' => 'talent:2']);
        $other = $this->contentFor($this->supervisor);

        $this->deleteJson(self::ENDPOINT.'/talentName:1')->assertOk();

        // The content keeps its talent, label, and status in list, detail, and workflow.
        $row = collect($this->getJson('/api/creative-desk/contents?date_from=2000-01-01&date_to=2100-01-01')->assertOk()->json('data'))->firstWhere('id', $used->id);
        $this->assertSame(['id' => 'talentName:1', 'label' => 'Talent 1'], $row['talent']);
        foreach (["/api/creative-desk/contents/{$used->id}", "/api/creative-desk/contents/{$used->id}/workflow"] as $url) {
            $this->getJson($url)
                ->assertOk()
                ->assertJsonPath('data.talent_name', 'talentName:1')
                ->assertJsonPath('data.talent.label', 'Talent 1')
                ->assertJsonPath('data.talent_status', 'talent:2');
        }

        // New assignment: PATCH /talent accepts active talents only, and create takes no talent at all.
        $this->patchJson("/api/creative-desk/contents/{$other->id}/talent", ['talent_name' => 'talentName:1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_name']);
        $this->postJson('/api/creative-desk/contents', [
            'title' => 'Konten Baru',
            'app' => 'app:1',
            'type' => 'Video',
            'pic_division_id' => $this->marketing->id,
            'pic_account_id' => $this->supervisor->id,
            'marketing_user_id' => $this->supervisor->id,
            'talent_name' => 'talentName:1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['talent_name']);

        $this->assertNull($other->fresh()->talent_name);
        $this->assertSame(2, Content::count());
        $this->assertSame('talent:2', $used->fresh()->talent_status);
    }

    public function test_status_talent_needs_a_talent_and_clearing_the_talent_clears_it(): void
    {
        $this->actingAs($this->supervisor);
        $content = $this->contentFor($this->supervisor);
        $url = "/api/creative-desk/contents/{$content->id}";

        $this->patchJson("{$url}/talent-status", ['talent_status' => 'talent:2'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.talent_status.0', 'Status Talent hanya dapat diisi bila konten sudah memiliki Talent.');
        $this->patchJson("{$url}/talent-status", ['talent_status' => null])->assertOk();
        $this->assertNull($content->fresh()->talent_status);

        // One talent per content: a list of talents is not a valid value.
        $this->patchJson("{$url}/talent", ['talent_name' => ['talentName:1', 'talentName:2']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['talent_name']);

        $this->patchJson("{$url}/talent", ['talent_name' => 'talentName:1'])->assertOk();
        $this->patchJson("{$url}/talent-status", ['talent_status' => 'talent:2'])
            ->assertOk()
            ->assertJsonPath('data.talent_status', 'talent:2');

        $this->patchJson("{$url}/talent", ['talent_name' => null])
            ->assertOk()
            ->assertJsonPath('data.talent_name', null)
            ->assertJsonPath('data.talent_status', null);
        $this->assertNull($content->fresh()->talent_status);

        // A status left without a talent by older data is cleared the same way.
        Content::whereKey($content->id)->update(['talent_status' => 'talent:3']);
        $this->patchJson("{$url}/talent", ['talent_name' => null])->assertOk()->assertJsonPath('data.talent_status', null);
        $this->assertNull($content->fresh()->talent_status);
    }
}
