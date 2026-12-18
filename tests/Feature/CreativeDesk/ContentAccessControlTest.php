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
use Tests\TestCase;

/**
 * CreativeDesk role access: every logged-in account reads; Admin, Manager, and a Marketing/Creative Supervisor
 * manage; Staff and Freelance only work their own stage; everyone else is read only.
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

    public function test_pic_marketing_edits_content_and_talent_and_pic_produksi_edits_the_result_link(): void
    {
        $this->actingAs($this->mktPic)->patchJson($this->url(), ['title' => 'Judul baru', 'notes' => 'Catatan'])->assertOk();
        foreach (['app' => 'app:1', 'priority' => 'priority:1', 'created_date' => '2026-12-01', 'type_no' => 99, 'production_start_date' => '2026-12-20'] as $field => $value) {
            $this->actingAs($this->mktPic)->patchJson($this->url(), [$field => $value])->assertForbidden();
        }
        $this->actingAs($this->supervisor)->patchJson($this->url(), ['priority' => 'priority:1'])->assertOk();
        $this->actingAs($this->mktPic)->patchJson($this->url('/talent'), ['talent_name' => 'talentName:1'])->assertOk();
        $this->actingAs($this->mktPic)->patchJson($this->url('/talent-status'), ['talent_status' => 'talent:2'])->assertOk();
        $this->actingAs($this->mktPic)
            ->patchJson($this->url('/result-link'), ['link' => 'https://drive.google.com/a'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Anda hanya memiliki akses lihat pada konten ini.']);

        $this->actingAs($this->crtPic)->patchJson($this->url('/result-link'), ['link' => 'https://drive.google.com/b'])->assertOk();
        $this->actingAs($this->crtPic)->patchJson($this->url(), ['title' => 'Judul lain'])->assertForbidden();
        $this->actingAs($this->crtPic)->patchJson($this->url('/talent'), ['talent_name' => 'talentName:1'])->assertOk();
        $this->actingAs($this->crtPic)->patchJson($this->url('/talent-status'), ['talent_status' => 'talent:2'])->assertOk();

        foreach ([$this->otherMkt, $this->freelance, $this->opsStaff] as $readOnly) {
            $this->actingAs($readOnly)->patchJson($this->url(), ['title' => 'X'])->assertForbidden();
            $this->actingAs($readOnly)->patchJson($this->url('/talent-status'), ['talent_status' => null])->assertForbidden();
            $this->actingAs($readOnly)->patchJson($this->url('/result-link'), ['link' => 'https://drive.google.com/c'])->assertForbidden();
        }

        $fresh = $this->content->fresh();
        $this->assertSame('Judul baru', $fresh->title);
        $this->assertSame('https://drive.google.com/b', $fresh->link);
        $this->assertSame('talent:2', $fresh->talent_status);
    }

    public function test_abilities_follow_the_same_rules_as_the_endpoints(): void
    {
        $abilities = fn (Account $actor) => $this->actingAs($actor)->getJson($this->url())->assertOk()->json('data.abilities');

        $flags = fn (bool $manage, bool $update, bool $assigned, bool $link) => [
            'manage' => $manage,
            'update' => $update,
            'update_talent' => $assigned,
            'update_result_link' => $link,
            'change_production_status' => $assigned,
            'production_status_targets' => $assigned ? null : [],
        ];

        // Both assigned PICs change Talent and every status, whatever the current stage.
        foreach (['creative:1', 'creative:3', 'creative:6'] as $status) {
            Content::whereKey($this->content->id)->update(['production_status' => $status]);
            $this->assertSame($flags(true, true, true, true), $abilities($this->supervisor));
            $this->assertSame($flags(false, true, true, false), $abilities($this->mktPic));
            $this->assertSame($flags(false, false, true, true), $abilities($this->crtPic));
            $this->assertSame($flags(false, false, false, false), $abilities($this->otherMkt));
            $this->assertSame($flags(false, false, false, false), $abilities($this->opsStaff));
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
