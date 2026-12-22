<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Platform;
use App\Models\Role;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\PlatformSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentChangeHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $marketing;

    private Account $otherMarketing;

    private Account $creative;

    private Division $creativeDivision;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class, PlatformSeeder::class]);

        $marketingDivision = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->creativeDivision = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);

        $this->admin = $this->account('Rina Supervisor', $marketingDivision, Role::SUPERVISOR);
        $this->marketing = $this->account('Nadia Marketing', $marketingDivision);
        $this->otherMarketing = $this->account('Maya Marketing', $marketingDivision);
        $this->creative = $this->account('Dimas Creative', $this->creativeDivision);
    }

    public function test_content_edits_are_recorded_once_with_readable_labels(): void
    {
        $id = $this->createContent();
        $payload = [
            'title' => 'Judul baru',
            'notes' => 'Catatan baru',
            'sheet' => ['concept' => 'Konsep', 'stages' => [['id' => 's1', 'label' => 'Opening', 'script' => 'Naskah baru']]],
        ];

        $this->patchJson("/api/creative-desk/contents/{$id}", $payload)->assertOk();
        $recorded = ContentEvent::count();
        $history = collect($this->patchJson("/api/creative-desk/contents/{$id}", $payload)->assertOk()->json('data.change_history'));

        $this->assertSame($recorded, ContentEvent::count(), 'Resaving the same values adds nothing.');
        $script = $history->firstWhere('field_label', 'Tahapan Opening - Naskah');
        $this->assertSame([null, 'Naskah baru'], [$script['from_value'], $script['to_value']]);
        $this->assertSame('Judul Konten', $history->firstWhere('field', 'title')['field_label']);
        $this->assertSame('Rina Supervisor', $script['actor_fullname']);
    }

    public function test_marketing_pic_and_link_show_old_and_new_names_even_after_deactivation(): void
    {
        $id = $this->createContent();

        $this->patchJson("/api/creative-desk/contents/{$id}/marketing-pic", ['marketing_user_id' => $this->otherMarketing->id])->assertOk();
        $this->patchJson("/api/creative-desk/contents/{$id}/result-link", ['link' => 'https://example.com/hasil'])->assertOk();
        $this->marketing->update(['is_active' => false]);

        $data = $this->getJson("/api/creative-desk/contents/{$id}")->assertOk()->json('data');
        $history = collect($data['change_history']);
        $change = $history->where('field', 'marketing_user_id')->firstWhere('from_value', 'Nadia Marketing');

        $this->assertSame('Maya Marketing', $change['to_value']);
        $this->assertSame('PIC Marketing', $change['field_label']);
        $this->assertSame('https://example.com/hasil', $history->firstWhere('field', 'link')['to_value']);
        $this->assertSame('Dimas Creative', $data['assignment_history'][0]['to_label']);
    }

    public function test_assigning_a_deactivated_account_is_refused_and_not_recorded(): void
    {
        $id = $this->createContent();
        $recorded = ContentEvent::count();
        $this->otherMarketing->update(['is_active' => false]);

        $this->patchJson("/api/creative-desk/contents/{$id}/marketing-pic", ['marketing_user_id' => $this->otherMarketing->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('marketing_user_id');

        $this->assertSame($recorded, ContentEvent::count());
    }

    public function test_talent_apps_and_priority_are_recorded_with_option_labels(): void
    {
        $id = $this->createContent();
        $label = fn (string $option): string => Option::findOrFail($option)->label;
        $jadisekdinId = $this->platformId('jadisekdin');

        $this->patchJson("/api/creative-desk/contents/{$id}/talent", ['talent_name' => 'talentName:1'])->assertOk();
        $this->patchJson("/api/creative-desk/contents/{$id}/talent-status", ['talent_status' => 'talent:1'])->assertOk();
        $data = $this->patchJson("/api/creative-desk/contents/{$id}", ['platform_id' => $jadisekdinId, 'priority' => 'priority:3'])->assertOk()->json('data');
        $history = collect($data['change_history'])->keyBy('field');

        $this->assertSame($label('talentName:1'), $history['talent_name']['to_value']);
        $this->assertSame($label('talent:1'), $history['talent_status']['to_value']);
        $this->assertSame('Apps', $history['platform_id']['field_label']);
        $this->assertSame(['JADIASN', 'JADISEKDIN'], [$history['platform_id']['from_value'], $history['platform_id']['to_value']]);
        $this->assertSame($label('priority:3'), $history['priority']['to_value']);
    }

    public function test_apps_change_history_uses_platform_names_and_preserves_legacy_app_events(): void
    {
        $id = $this->createContent();
        $jadisekdin = Platform::where('slug', 'jadisekdin')->firstOrFail();

        $this->patchJson("/api/creative-desk/contents/{$id}", ['platform_id' => $jadisekdin->id])->assertOk();
        $eventCountAfterChange = ContentEvent::where('content_id', $id)->where('field', 'platform_id')->count();
        $this->assertSame(1, $eventCountAfterChange);

        // Resaving the same platform_id adds no duplicate history row.
        $this->patchJson("/api/creative-desk/contents/{$id}", ['platform_id' => $jadisekdin->id])->assertOk();
        $this->assertSame(1, ContentEvent::where('content_id', $id)->where('field', 'platform_id')->count());

        // Renaming the platform reflects the current Master Platform name in History.
        $jadisekdin->update(['name' => 'JadiSekdin Baru']);

        // Legacy History row with field = 'app' remains readable with option labels alongside new platform_id rows.
        ContentEvent::create([
            'content_id' => $id,
            'user_id' => $this->admin->id,
            'field' => 'app',
            'from_value' => 'app:1',
            'to_value' => 'app:2',
            'at' => now()->subMinute(),
        ]);

        $history = collect($this->getJson("/api/creative-desk/contents/{$id}")->assertOk()->json('data.change_history'));
        $platformEvent = $history->firstWhere('field', 'platform_id');
        $legacyAppEvent = $history->firstWhere('field', 'app');

        $this->assertNotNull($platformEvent);
        $this->assertSame('Apps', $platformEvent['field_label']);
        $this->assertSame(['JADIASN', 'JadiSekdin Baru'], [$platformEvent['from_value'], $platformEvent['to_value']]);

        $this->assertNotNull($legacyAppEvent);
        $this->assertSame('Apps', $legacyAppEvent['field_label']);
        $this->assertSame(['JadiASN', 'JadiSEKDIN'], [$legacyAppEvent['from_value'], $legacyAppEvent['to_value']]);
    }

    public function test_renaming_or_reordering_a_stage_records_only_that_change(): void
    {
        $id = $this->createContent();
        $hook = ['id' => 's1', 'label' => 'Hook', 'script' => 'Naskah hook'];
        $cta = ['id' => 's2', 'label' => 'CTA', 'script' => 'Naskah CTA'];
        $save = fn (array ...$stages) => $this->patchJson("/api/creative-desk/contents/{$id}", ['sheet' => ['stages' => $stages]])->assertOk();
        $added = fn (int $since): array => ContentEvent::where('id', '>', $since)->orderBy('id')->get(['field', 'from_value', 'to_value'])
            ->map(fn (ContentEvent $event) => [$event->field, $event->from_value, $event->to_value])->all();

        $save($hook, $cta);
        $since = (int) ContentEvent::max('id');
        $save(['label' => 'Pembuka'] + $hook, $cta);
        $this->assertSame([['sheet|stages|Pembuka|label', 'Hook', 'Pembuka']], $added($since));

        $since = (int) ContentEvent::max('id');
        $save($cta, ['label' => 'Pembuka'] + $hook);
        $this->assertSame([['sheet|stages||order', 'Pembuka, CTA', 'CTA, Pembuka']], $added($since));
    }

    public function test_removing_a_default_named_stage_reads_cleanly_without_footage_mode(): void
    {
        $id = $this->createContent();
        $stage = ['id' => 's1', 'label' => 'Tahapan 3', 'script' => 'Naskah', 'footage_mode' => 'link'];

        $this->patchJson("/api/creative-desk/contents/{$id}", ['sheet' => ['stages' => [$stage]]])->assertOk();
        $data = $this->patchJson("/api/creative-desk/contents/{$id}", ['sheet' => ['stages' => []]])->assertOk()->json('data');
        $labels = collect($data['change_history'])->pluck('field_label');

        $this->assertContains('Tahapan 3 - Naskah', $labels);
        $this->assertNotContains('Tahapan 3 - Jenis Footage', $labels);
    }

    private function createContent(): int
    {
        return (int) $this->actingAs($this->admin)->postJson('/api/creative-desk/contents', [
            'title' => 'Judul awal',
            'platform_id' => $this->platformId('jadiasn'),
            'type' => 'Video',
            'pic_division_id' => $this->creativeDivision->id,
            'pic_account_id' => $this->creative->id,
            'marketing_user_id' => $this->marketing->id,
        ])->assertCreated()->json('data.id');
    }

    private function platformId(string $slug): int
    {
        return (int) Platform::where('slug', $slug)->value('id');
    }

    private function account(string $name, Division $division, string $role = Role::EMPLOYEE): Account
    {
        return Account::create([
            'fullname' => $name,
            'username' => strtolower(str_replace(' ', '.', $name)),
            'password' => 'Secret123!',
            'division_id' => $division->id,
            'role_id' => Role::where('code_role', $role)->value('id'),
            'is_active' => true,
        ]);
    }
}
