<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Role;
use App\Services\ContentWorkflowService;
use App\Services\WorksheetContentService;
use Carbon\CarbonImmutable;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CreativeDesk role access: every logged-in account reads; Admin, Manager, and a Marketing/Creative Supervisor
 * manage; the assigned PIC Marketing and PIC Produksi work on their content; everyone else is read only.
 */
class ContentAccessControlTest extends TestCase
{
    use RefreshDatabase;

    private Division $marketing;

    private Division $creative;

    private Division $ops;

    private Account $supervisor;

    private Account $mktPic;

    private Account $crtPic;

    private Account $otherMkt;

    private Account $freelance;

    private Account $opsStaff;

    private Content $content;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 17, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);

        $this->marketing = Division::create(['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing']);
        $this->creative = Division::create(['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative']);
        $this->ops = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $this->supervisor = $this->account('spv.mkt', Role::SUPERVISOR, $this->marketing);
        $this->mktPic = $this->account('mkt.a', Role::EMPLOYEE, $this->marketing);
        $this->crtPic = $this->account('crt.a', Role::FREELANCE, $this->creative);
        $this->otherMkt = $this->account('mkt.other', Role::EMPLOYEE, $this->marketing);
        $this->freelance = $this->account('crt.free', Role::FREELANCE, $this->creative);
        $this->opsStaff = $this->account('ops.a', Role::EMPLOYEE, $this->ops);

        $this->content = Content::factory()->create([
            'type' => 'Video',
            'production_status' => 'creative:1',
            'marketing_user_id' => $this->mktPic->id,
            'pic_account_id' => $this->crtPic->id,
            'pic_division_id' => $this->creative->id,
        ]);
    }

    private function account(string $username, string $role, Division $division): Account
    {
        return Account::create([
            'role_id' => Role::where('code_role', $role)->value('id'),
            'division_id' => $division->id,
            'fullname' => ucfirst($username),
            'username' => $username,
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    private function url(string $suffix = ''): string
    {
        return "/api/creative-desk/contents/{$this->content->id}{$suffix}";
    }

    public function test_every_logged_in_account_reads_and_guests_get_401(): void
    {
        $this->getJson('/api/creative-desk/contents')->assertUnauthorized();
        $this->patchJson($this->url('/marketing-pic'), ['marketing_user_id' => $this->mktPic->id])->assertUnauthorized();

        foreach ([$this->opsStaff, $this->otherMkt, $this->freelance] as $reader) {
            $this->actingAs($reader)->getJson('/api/creative-desk/contents')->assertOk()->assertJsonCount(1, 'data');
            $this->actingAs($reader)->getJson($this->url())->assertOk();
            $this->actingAs($reader)->getJson($this->url('/workflow'))->assertOk();
            $this->actingAs($reader)->getJson('/api/creative-desk/dashboard/kpi')->assertOk();
        }
    }

    public function test_only_managers_assign_pics_and_change_the_deadline(): void
    {
        $writes = [
            ['/pic', ['pic_division_id' => $this->marketing->id, 'pic_account_id' => $this->otherMkt->id]],
            ['/marketing-pic', ['marketing_user_id' => $this->otherMkt->id]],
            ['/deadline', ['upload_date' => '2026-12-30', 'reason' => 'Geser jadwal']],
        ];

        foreach ([$this->mktPic, $this->crtPic, $this->opsStaff] as $actor) {
            foreach ($writes as [$suffix, $payload]) {
                $this->actingAs($actor)->patchJson($this->url($suffix), $payload)->assertForbidden();
            }
        }

        $this->assertSame($this->mktPic->id, (int) $this->content->fresh()->marketing_user_id);

        foreach ($writes as [$suffix, $payload]) {
            $this->actingAs($this->supervisor)->patchJson($this->url($suffix), $payload)->assertOk();
        }
    }

    public function test_marketing_pic_endpoint_requires_an_active_marketing_account_and_logs_the_change(): void
    {
        $this->actingAs($this->supervisor)
            ->patchJson($this->url('/marketing-pic'), ['marketing_user_id' => $this->crtPic->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.marketing_user_id.0', 'PIC Marketing harus akun aktif dari divisi Marketing.');

        $this->actingAs($this->supervisor)
            ->patchJson($this->url('/marketing-pic'), ['marketing_user_id' => $this->otherMkt->id])
            ->assertOk()
            ->assertJsonPath('data.marketing_user_id', $this->otherMkt->id)
            ->assertJsonPath('data.marketing_label', 'Mkt.other');

        $event = ContentEvent::where('content_id', $this->content->id)->where('field', 'marketing_user_id')->sole();
        $this->assertSame((string) $this->mktPic->id, $event->from_value);
        $this->assertSame((string) $this->otherMkt->id, $event->to_value);
        $this->assertSame($this->supervisor->id, $event->user_id);
    }

    public function test_both_assigned_pics_edit_the_same_content_work_and_others_stay_read_only(): void
    {
        foreach ([$this->mktPic, $this->crtPic] as $i => $pic) {
            $sheet = ['stages' => [[
                'id' => 'stage-1',
                'label' => 'Hook',
                'script' => "Naskah {$i}",
                'footage_mode' => 'link',
                'footage_url' => "https://drive.google.com/file/d/footage-{$i}",
                'editing_note' => "Catatan editing {$i}",
            ]]];

            $this->actingAs($pic)
                ->patchJson($this->url(), ['title' => "Judul {$i}", 'notes' => "Catatan {$i}", 'sheet' => $sheet])
                ->assertOk()
                ->assertJsonPath('data.title', "Judul {$i}")
                ->assertJsonPath('data.sheet.stages.0.footage_url', "https://drive.google.com/file/d/footage-{$i}")
                ->assertJsonPath('data.sheet.stages.0.editing_note', "Catatan editing {$i}");
            $this->actingAs($pic)->patchJson($this->url('/result-link'), ['link' => "https://drive.google.com/hasil-{$i}"])->assertOk();
            $this->actingAs($pic)->patchJson($this->url('/talent'), ['talent_name' => 'talentName:1'])->assertOk();
            $this->actingAs($pic)->patchJson($this->url('/talent-status'), ['talent_status' => 'talent:2'])->assertOk();

            // PIC, deadline, and the planning fields stay with the managers.
            foreach (['platform_id' => 1, 'priority' => 'priority:1', 'created_date' => '2026-12-01', 'type_no' => 99, 'production_start_date' => '2026-12-20'] as $field => $value) {
                $this->actingAs($pic)->patchJson($this->url(), [$field => $value])->assertForbidden();
            }
            $this->actingAs($pic)->patchJson($this->url('/deadline'), ['upload_date' => '2026-12-28'])->assertForbidden();
        }
        $this->actingAs($this->supervisor)->patchJson($this->url(), ['priority' => 'priority:1'])->assertOk();

        foreach ([$this->otherMkt, $this->freelance, $this->opsStaff] as $readOnly) {
            $this->actingAs($readOnly)
                ->patchJson($this->url(), ['title' => 'X'])
                ->assertForbidden()
                ->assertExactJson(['message' => 'Anda hanya memiliki akses lihat pada konten ini.']);
            $this->actingAs($readOnly)->patchJson($this->url(), ['sheet' => ['stages' => []]])->assertForbidden();
            $this->actingAs($readOnly)->patchJson($this->url('/talent-status'), ['talent_status' => null])->assertForbidden();
            $this->actingAs($readOnly)->patchJson($this->url('/result-link'), ['link' => 'https://drive.google.com/c'])->assertForbidden();
        }

        $fresh = $this->content->fresh();
        $this->assertSame('Judul 1', $fresh->title);
        $this->assertSame('https://drive.google.com/hasil-1', $fresh->link);
        $this->assertSame('talent:2', $fresh->talent_status);
    }

    public function test_a_pic_reassigned_before_the_save_is_rejected_on_the_locked_row(): void
    {
        $bima = $this->account('bima', Role::EMPLOYEE, $this->marketing);
        $workflow = app(ContentWorkflowService::class);
        $worksheet = app(WorksheetContentService::class);

        // Ayu (PIC Marketing) passed the request check on a copy read before the reassignment to Bima.
        $stale = Content::findOrFail($this->content->id);
        Content::whereKey($this->content->id)->update(['marketing_user_id' => $bima->id]);
        $ayu = $this->mktPic;

        $this->expectRejected(fn () => $worksheet->update($stale, ['title' => 'Judul Ayu'], $ayu));
        $this->expectRejected(fn () => $workflow->updateTalent($stale, 'talentName:1', $ayu));
        $this->expectRejected(fn () => $workflow->updateTalentStatus($stale, 'talent:2', $ayu));
        $this->expectRejected(fn () => $workflow->updateResultLink($stale, 'https://drive.google.com/ayu', $ayu));

        try {
            $workflow->updateProductionStatus($stale, 'creative:2', $ayu);
            $this->fail('A reassigned PIC must not change the status.');
        } catch (AuthorizationException) {
        }

        // The same holds for the PIC Produksi.
        Content::whereKey($this->content->id)->update(['pic_account_id' => $bima->id]);
        $this->expectRejected(fn () => $workflow->updateResultLink($stale, 'https://drive.google.com/crt', $this->crtPic));

        $fresh = $this->content->fresh();
        $this->assertSame($this->content->title, $fresh->title);
        $this->assertNull($fresh->link);
        $this->assertNull($fresh->talent_name);
        $this->assertSame('creative:1', $fresh->production_status);
        $this->assertSame(0, ContentEvent::where('content_id', $this->content->id)->count());

        // The new PIC saves on the same stale copy.
        $this->assertSame('Judul Bima', $worksheet->update($stale, ['title' => 'Judul Bima'], $bima)->title);
    }

    private function expectRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('A reassigned PIC must not save.');
        } catch (AuthorizationException $e) {
            $this->assertSame('Anda hanya memiliki akses lihat pada konten ini.', $e->getMessage());
        }
    }

    public function test_abilities_follow_the_same_rules_as_the_endpoints(): void
    {
        $abilities = fn (Account $actor) => $this->actingAs($actor)->getJson($this->url())->assertOk()->json('data.abilities');

        $flags = fn (bool $manage, bool $assigned) => [
            'manage' => $manage,
            'update' => $assigned,
            'update_talent' => $assigned,
            'update_result_link' => $assigned,
            'change_production_status' => $assigned,
            'production_status_targets' => $assigned ? null : [],
        ];

        // Both assigned PICs have the same work rights, whatever the current stage.
        foreach (['creative:1', 'creative:3', 'creative:6'] as $status) {
            Content::whereKey($this->content->id)->update(['production_status' => $status]);
            $this->assertSame($flags(true, true), $abilities($this->supervisor));
            $this->assertSame($flags(false, true), $abilities($this->mktPic));
            $this->assertSame($flags(false, true), $abilities($this->crtPic));
            $this->assertSame($flags(false, false), $abilities($this->otherMkt));
            $this->assertSame($flags(false, false), $abilities($this->opsStaff));
        }

        $this->actingAs($this->supervisor)->getJson('/api/creative-desk/contents')->assertJsonPath('meta.can_manage', true);
        $this->actingAs($this->mktPic)->getJson('/api/creative-desk/contents')->assertJsonPath('meta.can_manage', false);

        $listed = $this->actingAs($this->crtPic)->getJson('/api/creative-desk/contents')->assertOk()->json('data.0.abilities');
        $this->assertSame($abilities($this->crtPic), $listed);
    }

    public function test_my_tasks_scope_lists_contents_where_the_account_is_either_pic(): void
    {
        $other = Content::factory()->create([
            'marketing_user_id' => $this->otherMkt->id,
            'pic_account_id' => $this->freelance->id,
            'pic_division_id' => $this->creative->id,
        ]);
        $unassigned = Content::factory()->create(['marketing_user_id' => null]);

        $ids = fn (Account $actor, string $query) => collect(
            $this->actingAs($actor)->getJson("/api/creative-desk/contents{$query}")->assertOk()->json('data'),
        )->pluck('id')->sort()->values()->all();

        $this->assertSame([$this->content->id], $ids($this->mktPic, '?scope=my_tasks'));
        $this->assertSame([$this->content->id], $ids($this->crtPic, '?scope=my_tasks'));
        $this->assertSame([$other->id], $ids($this->freelance, '?scope=my_tasks'));
        $this->assertSame([], $ids($this->opsStaff, '?scope=my_tasks'));
        $this->assertSame(
            collect([$this->content->id, $other->id, $unassigned->id])->sort()->values()->all(),
            $ids($this->mktPic, '?scope=all'),
        );

        $this->actingAs($this->crtPic)
            ->getJson('/api/creative-desk/contents/summary?scope=my_tasks')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->actingAs($this->mktPic)->getJson('/api/creative-desk/contents?scope=mine')->assertUnprocessable();
    }
}
