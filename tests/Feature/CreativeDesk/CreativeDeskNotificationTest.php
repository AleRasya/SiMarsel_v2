<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Platform;
use App\Models\Role;
use App\Services\ContentWorkflowService;
use App\Services\WorksheetContentService;
use Database\Seeders\CreativeDeskOptionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreativeDeskNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_assignment_and_semantic_workflow_notifications_resolve_expected_recipients(): void
    {
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);
        $mkt = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $crt = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $seo = Division::create(['code_division' => 'SEO', 'name' => 'SEO']);
        $actor = $this->account(Role::SUPERVISOR, $mkt, 'actor');
        $marketingPic = $this->account(Role::EMPLOYEE, $mkt, 'marketing-pic');
        $creativePic = $this->account(Role::EMPLOYEE, $crt, 'creative-pic');
        $mktSupervisor = $this->account(Role::SUPERVISOR, $mkt, 'mkt-spv');
        $crtSupervisor = $this->account(Role::SUPERVISOR, $crt, 'crt-spv');
        $seoSupervisor = $this->account(Role::SUPERVISOR, $seo, 'seo-spv');
        $crtManager = $this->account(Role::MANAGER, $crt, 'crt-mgr');
        $mktManager = $this->account(Role::MANAGER, $mkt, 'mkt-mgr');
        $otherManager = $this->account(Role::MANAGER, $seo, 'seo-mgr');
        $admin = $this->account(Role::ADMIN, $seo, 'qc-admin');
        $workflow = app(ContentWorkflowService::class);
        $initialPic = $this->account(Role::EMPLOYEE, $seo, 'initial-pic');
        $content = Content::factory()->create(['production_status' => 'creative:1', 'pic_division_id' => $seo->id, 'pic_account_id' => $initialPic->id, 'marketing_user_id' => $actor->id]);

        $workflow->assignPic($content, (int) $crt->id, (int) $creativePic->id, $actor);
        $workflow->assignMarketingPic($content, (int) $marketingPic->id, $actor);
        $this->assertSame(1, $creativePic->notifications()->where('type', 'content.assigned')->count());
        $this->assertSame(1, $marketingPic->notifications()->where('type', 'content.assigned')->count());
        $assigned = $creativePic->notifications()->where('type', 'content.assigned')->firstOrFail();
        $this->assertSame('action', $assigned->data['severity']);
        $this->assertNotEmpty($assigned->data['subject']['label']);
        $this->assertNotEmpty($assigned->data['actor']['name']);
        $this->assertSame(0, $actor->notifications()->count());

        $workflow->updateProductionStatus($content->fresh(), 'creative:4', $actor);
        foreach ([$marketingPic, $mktSupervisor, $crtSupervisor] as $recipient) {
            $this->assertSame(1, $recipient->notifications()->where('type', 'content.qc_requested')->count(), $recipient->username);
        }
        // PO decision: no Manager receives "Konten masuk QC", not even the Manager of either PIC division.
        foreach ([$crtManager, $mktManager, $seoSupervisor, $otherManager, $admin, $actor] as $excluded) {
            $this->assertSame(0, $excluded->notifications()->where('type', 'content.qc_requested')->count(), $excluded->username);
        }
        $qc = $marketingPic->notifications()->where('type', 'content.qc_requested')->firstOrFail();
        $this->assertSame('Konten masuk QC: '.$content->title, $qc->data['title']);
        $this->assertSame('PIC: creative-pic', $qc->data['body']);
        $this->assertSame('action', $qc->data['severity']);
        $this->assertNotEmpty($qc->data['subject']['label']);
        $this->assertNotEmpty($qc->data['actor']['name']);

        $workflow->updateProductionStatus($content->fresh(), 'creative:5', $actor);
        $revision = $creativePic->notifications()->where('type', 'content.revision_requested')->firstOrFail();
        $this->assertSame('Revisi diminta: '.$content->title, $revision->data['title']);
        $this->assertSame('action', $revision->data['severity']);
        $this->assertNotEmpty($revision->data['subject']['label']);
        $this->assertNotEmpty($revision->data['actor']['name']);
        $this->assertSame(1, $creativePic->notifications()->where('type', 'content.revision_requested')->count());
        $this->assertSame(1, $marketingPic->notifications()->where('type', 'content.revision_requested')->count());
        $workflow->updateProductionStatus($content->fresh(), 'creative:6', $actor);
        $ready = $marketingPic->notifications()->where('type', 'content.ready_to_post')->firstOrFail();
        $this->assertSame('Siap diposting: '.$content->title, $ready->data['title']);
        $this->assertSame('info', $ready->data['severity']);
        $this->assertNotEmpty($ready->data['subject']['label']);
        $this->assertNotEmpty($ready->data['actor']['name']);
        $this->assertSame(1, $marketingPic->notifications()->where('type', 'content.ready_to_post')->count());
        $workflow->updateProductionStatus($content->fresh(), 'creative:7', $actor, '2026-12-23');
        $this->assertSame(0, $creativePic->notifications()->where('type', 'content.ready_to_post')->count());
        $workflow->updateProductionStatus($content->fresh(), 'creative:7', $actor, '2026-12-23');
        $this->assertSame(1, $marketingPic->notifications()->where('type', 'content.ready_to_post')->count());
    }

    public function test_deadline_change_includes_reason_and_archived_or_denied_mutations_do_not_notify(): void
    {
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);
        $mkt = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $crt = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $actor = $this->account(Role::SUPERVISOR, $mkt, 'deadline-actor');
        $pic = $this->account(Role::EMPLOYEE, $crt, 'deadline-pic');
        $marketingPic = $this->account(Role::EMPLOYEE, $mkt, 'deadline-marketing');
        $content = Content::factory()->create(['production_status' => 'creative:1', 'pic_division_id' => $crt->id, 'pic_account_id' => $pic->id, 'marketing_user_id' => $marketingPic->id, 'upload_date' => '2026-12-20']);
        app(ContentWorkflowService::class)->updateDeadline($content, '2026-12-24', 'Schedule confirmed', $actor);
        $notice = $pic->notifications()->where('type', 'content.deadline_changed')->firstOrFail();
        $this->assertStringContainsString('2026-12-24: Schedule confirmed', $notice->data['body']);
        $this->assertSame(1, $marketingPic->notifications()->where('type', 'content.deadline_changed')->count());

        $content->update(['archived' => true]);
        try {
            app(ContentWorkflowService::class)->updateProductionStatus($content, 'creative:4', $actor);
            $this->fail('Archived content mutation should be rejected.');
        } catch (ValidationException) {
        }
        $before = $pic->notifications()->count();
        try {
            app(ContentWorkflowService::class)->updateDeadline($content, '2026-12-25', null, $actor);
            $this->fail('Archived deadline mutation should be rejected.');
        } catch (ValidationException) {
        }
        $this->assertSame($before, $pic->notifications()->count());

        $content->update(['archived' => false]);
        $unassigned = $this->account(Role::EMPLOYEE, $crt, 'unassigned-user');
        try {
            app(ContentWorkflowService::class)->updateProductionStatus($content, 'creative:5', $unassigned);
            $this->fail('Unauthorized status mutation should be rejected.');
        } catch (AuthorizationException) {
        }
        $this->assertSame($before, $pic->notifications()->count());

        try {
            DB::transaction(function () use ($content, $actor): void {
                app(ContentWorkflowService::class)->updateProductionStatus($content, 'creative:4', $actor);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($before, $pic->notifications()->count());
    }

    public function test_content_creation_with_upload_date_notifies_assigned_pics_without_deadline_changed(): void
    {
        $this->seed([RoleSeeder::class, CreativeDeskOptionSeeder::class]);
        $mkt = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $crt = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $platform = Platform::create(['slug' => 'jadiasn', 'name' => 'JadiASN']);
        $actor = $this->account(Role::SUPERVISOR, $mkt, 'create-actor');
        $creativePic = $this->account(Role::EMPLOYEE, $crt, 'create-crt-pic');
        $marketingPic = $this->account(Role::EMPLOYEE, $mkt, 'create-mkt-pic');

        $content = app(WorksheetContentService::class)->create([
            'title' => 'Konten Baru Dengan Deadline',
            'platform_id' => $platform->id,
            'type' => 'Video',
            'pic_division_id' => $crt->id,
            'pic_account_id' => $creativePic->id,
            'marketing_user_id' => $marketingPic->id,
            'upload_date' => '2026-12-28',
        ], $actor);

        $this->assertSame('2026-12-28', $content->upload_date?->toDateString());
        $this->assertSame(1, $creativePic->notifications()->where('type', 'content.assigned')->count());
        $this->assertSame(1, $marketingPic->notifications()->where('type', 'content.assigned')->count());
        $this->assertSame(0, $creativePic->notifications()->where('type', 'content.deadline_changed')->count());
        $this->assertSame(0, $marketingPic->notifications()->where('type', 'content.deadline_changed')->count());
        $this->assertSame(0, $actor->notifications()->count());
    }

    private function account(string $role, Division $division, string $name): Account
    {
        return Account::create(['role_id' => (int) Role::where('code_role', $role)->value('id'), 'division_id' => $division->id, 'fullname' => $name, 'username' => $name, 'password' => 'Secret123!']);
    }
}
