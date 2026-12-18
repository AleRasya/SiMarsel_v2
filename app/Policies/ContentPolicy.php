<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Content;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\Response;

/**
 * CreativeDesk access. Every logged-in account may read. Admin, Manager, and a Supervisor of Marketing or Creative
 * manage every content and the CreativeDesk targets. Staff and Freelance work only on content they are assigned to,
 * as PIC Marketing (marketing_user_id) or PIC Produksi (pic_account_id): both change Talent and every Status Produksi,
 * the PIC Marketing edits the content, the PIC Produksi the result link. Everyone else is read only.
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
     * Title, Apps, notes, priority, sheet (script): managers or the PIC Marketing.
     */
    public function update(Account $actor, Content $content): Response
    {
        return $this->managesEverything($actor) || $this->isMarketingPic($actor, $content)
            ? Response::allow()
            : Response::deny(self::READ_ONLY_MESSAGE);
    }

    /**
     * Talent name and Talent status: managers or either assigned PIC.
     */
    public function updateTalent(Account $actor, Content $content): Response
    {
        return $this->worksOn($actor, $content)
            ? Response::allow()
            : Response::deny(self::READ_ONLY_MESSAGE);
    }

    /**
     * The edit result link belongs to the PIC Produksi (Editing and Revision).
     */
    public function updateResultLink(Account $actor, Content $content): Response
    {
        return $this->managesEverything($actor) || $this->isProductionPic($actor, $content)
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
        $changesStatus = $this->changeProductionStatus($actor, $content)->allowed();

        return [
            'manage' => $this->managesEverything($actor),
            'update' => $this->update($actor, $content)->allowed(),
            'update_talent' => $this->updateTalent($actor, $content)->allowed(),
            'update_result_link' => $this->updateResultLink($actor, $content)->allowed(),
            'change_production_status' => $changesStatus,
            'production_status_targets' => $changesStatus ? null : [],
        ];
    }

    private function managesEverything(Account $actor): bool
    {
        $actor->loadMissing(['role', 'division']);

        if ($actor->isAdmin() || $actor->isManager()) {
            return true;
        }

        return $actor->isSupervisor() && $this->inCreativeDeskDivision($actor);
    }

    private function worksOn(Account $actor, Content $content): bool
    {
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
