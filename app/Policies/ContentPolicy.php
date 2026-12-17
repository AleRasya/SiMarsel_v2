<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Content;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\Response;

/**
 * CreativeDesk access. Every logged-in account may read. Admin, Manager, and a Supervisor of Marketing or Creative
 * manage every content. Staff and Freelance may only work the stage they are assigned to: the PIC Marketing
 * (marketing_user_id) owns Script, Execution, QC, Ready, Posted, and Talent; the PIC Produksi (pic_account_id) owns
 * Editing and Revision and hands the content back to QC. Everyone else is read only.
 */
class ContentPolicy
{
    /**
     * Status Produksi semantics owned by the PIC Produksi; every other stage belongs to the PIC Marketing.
     *
     * @var list<string>
     */
    public const PIC_STAGE_SEMANTICS = ['Editing', 'Revision'];

    /**
     * Where the PIC Produksi may move the content from their own stages.
     *
     * @var list<string>
     */
    public const PIC_TARGET_SEMANTICS = ['Editing', 'Revision', 'QC'];

    private const READ_ONLY_MESSAGE = 'Anda hanya memiliki akses lihat pada konten ini.';

    /**
     * Create content, assign PICs, change the deadline: Admin and Manager from any division, or a Supervisor of
     * Marketing or Creative.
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
     * Talent name and Talent status belong to the PIC Marketing.
     */
    public function updateTalent(Account $actor, Content $content): Response
    {
        return $this->update($actor, $content);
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
     * Status Produksi and published_date: the owner of the current stage moves the content on.
     */
    public function changeProductionStatus(Account $actor, Content $content, ?string $currentSemantic, ?string $targetSemantic): Response
    {
        if ($this->managesEverything($actor)) {
            return Response::allow();
        }

        $onPicStage = in_array((string) $currentSemantic, self::PIC_STAGE_SEMANTICS, true);

        if (! $onPicStage && $this->isMarketingPic($actor, $content)) {
            return Response::allow();
        }

        if ($onPicStage && $this->isProductionPic($actor, $content)) {
            return in_array((string) $targetSemantic, self::PIC_TARGET_SEMANTICS, true)
                ? Response::allow()
                : Response::deny('PIC Produksi hanya dapat mengubah Status Produksi ke Editing, Revision, atau QC.');
        }

        return Response::deny('Tahap ini bukan penugasan Anda; hanya PIC tahap ini yang dapat mengubah Status Produksi.');
    }

    /**
     * Action flags for the UI; the endpoints check the same rules. production_status_targets lists the Status
     * Produksi semantics the actor may pick now: null for every status, [] for none.
     *
     * @return array<string, bool|list<string>|null>
     */
    public function abilities(Account $actor, Content $content): array
    {
        $current = $content->productionStatusOption?->semantic;
        $targets = match (true) {
            $this->managesEverything($actor) => null,
            ! in_array((string) $current, self::PIC_STAGE_SEMANTICS, true) && $this->isMarketingPic($actor, $content) => null,
            in_array((string) $current, self::PIC_STAGE_SEMANTICS, true) && $this->isProductionPic($actor, $content) => self::PIC_TARGET_SEMANTICS,
            default => [],
        };

        return [
            'manage' => $this->managesEverything($actor),
            'update' => $this->update($actor, $content)->allowed(),
            'update_talent' => $this->updateTalent($actor, $content)->allowed(),
            'update_result_link' => $this->updateResultLink($actor, $content)->allowed(),
            'change_production_status' => $targets !== [],
            'production_status_targets' => $targets,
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
