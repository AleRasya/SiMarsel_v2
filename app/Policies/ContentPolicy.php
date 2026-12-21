<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Content;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\Response;

/**
 * CreativeDesk access. Every logged-in account may read. Admin, Manager, and a Supervisor of Marketing or Creative
 * manage every content and the CreativeDesk targets. Staff and Freelance work only on content they are assigned to,
 * as PIC Marketing (marketing_user_id) or PIC Produksi (pic_account_id): both edit the content work (title, notes,
 * sheet, footage, editing notes, result link), Talent, and every Status Produksi. Everyone else is read only.
 */
class ContentPolicy
{
    private const READ_ONLY_MESSAGE = 'Anda hanya memiliki akses lihat pada konten ini.';

    /**
     * Create content, assign PICs, change the deadline, manage targets: Admin and Manager from any division, or a
     * Supervisor of Marketing or Creative.
     */
    public function manage(Account $actor): Response
    {
        return $this->managesEverything($actor)
            ? Response::allow()
            : Response::deny('Hanya Admin, Manager, atau Supervisor Marketing/Creative yang dapat melakukan tindakan ini.');
    }

    /**
     * Content work (Edit Konten fields, Talent, Talent status, result link): managers or either assigned PIC. The
     * services check it again on the locked row, so a PIC reassigned meanwhile is rejected.
     */
    public function update(Account $actor, Content $content): Response
    {
        return $this->worksOn($actor, $content)
            ? Response::allow()
            : Response::deny(self::READ_ONLY_MESSAGE);
    }

    /**
     * Status Produksi and published_date: managers or either assigned PIC, to any status; the workflow rules stay in
     * the service.
     */
    public function changeProductionStatus(Account $actor, Content $content): Response
    {
        return $this->worksOn($actor, $content)
            ? Response::allow()
            : Response::deny('Hanya PIC yang ditugaskan, Admin, Manager, atau Supervisor yang dapat mengubah Status Produksi.');
    }

    /**
     * Action flags for the UI; the endpoints check the same rules. production_status_targets lists the Status
     * Produksi semantics the actor may pick: null for every status, [] for none.
     *
     * @return array<string, bool|list<string>|null>
     */
    public function abilities(Account $actor, Content $content): array
    {
        $works = $this->worksOn($actor, $content);

        return [
            'manage' => $this->managesEverything($actor),
            'update' => $works,
            'update_talent' => $works,
            'update_result_link' => $works,
            'change_production_status' => $works,
            'production_status_targets' => $works ? null : [],
        ];
    }

    private function managesEverything(Account $actor): bool
    {
        if (! $actor->is_active) {
            return false;
        }

        $actor->loadMissing(['role', 'division']);

        if ($actor->role === null) {
            return false;
        }

        if ($actor->isAdmin() || $actor->isManager()) {
            return true;
        }

        return $actor->isSupervisor() && $this->inCreativeDeskDivision($actor);
    }

    private function worksOn(Account $actor, Content $content): bool
    {
        if (! $actor->is_active) {
            return false;
        }

        return $this->managesEverything($actor)
            || $this->isMarketingPic($actor, $content)
            || $this->isProductionPic($actor, $content);
    }

    private function isMarketingPic(Account $actor, Content $content): bool
    {
        return $content->marketing_user_id !== null
            && (int) $content->marketing_user_id === (int) $actor->id
            && CreativeDeskDashboardFilter::isMarketingDivision($actor->division?->code_division);
    }

    private function isProductionPic(Account $actor, Content $content): bool
    {
        return $content->pic_account_id !== null
            && (int) $content->pic_account_id === (int) $actor->id
            && $this->inCreativeDeskDivision($actor);
    }

    private function inCreativeDeskDivision(Account $actor): bool
    {
        $code = $actor->division?->code_division;

        return CreativeDeskDashboardFilter::isMarketingDivision($code)
            || CreativeDeskDashboardFilter::isCreativeDivision($code);
    }
}
