<?php

namespace App\Policies;

use App\Models\Account;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\Response;

class ContentPolicy
{
    /**
     * Status Produksi semantics that Creative division accounts may assign.
     *
     * @var list<string>
     */
    public const CREATIVE_ALLOWED_TARGET_SEMANTICS = ['Script', 'Execution', 'Editing', 'QC'];

    /**
     * Status Produksi semantics locked to Admin, Manager, or Marketing division.
     *
     * @var list<string>
     */
    public const MARKETING_LOCKED_CURRENT_SEMANTICS = ['Ready', 'Posted'];

    /**
     * Determine whether the actor may create new content in Creative Desk.
     */
    public function create(Account $user): Response
    {
        $user->loadMissing(['role', 'division']);

        $denied = Response::deny('Hanya Admin, Manager, atau anggota divisi Marketing dan Creative (non-Freelance) yang dapat membuat konten.');

        if (! $user->is_active || $user->role === null || $user->isFreelance()) {
            return $denied;
        }

        if ($user->isAdmin() || $user->isManager()) {
            return Response::allow();
        }

        $divisionCode = $user->division?->code_division;

        if (CreativeDeskDashboardFilter::isMarketingDivision($divisionCode) || CreativeDeskDashboardFilter::isCreativeDivision($divisionCode)) {
            return Response::allow();
        }

        return $denied;
    }

    /**
     * Determine whether the actor may change Status Produksi (production_status) or correct published_date.
     */
    public function changeProductionStatus(Account $actor, ?string $currentSemantic, ?string $targetSemantic): Response
    {
        $actor->loadMissing(['role', 'division']);

        if ($actor->isAdmin() || $actor->isManager()) {
            return Response::allow();
        }

        $divisionCode = $actor->division?->code_division;

        if (CreativeDeskDashboardFilter::isMarketingDivision($divisionCode)) {
            return Response::allow();
        }

        if (CreativeDeskDashboardFilter::isCreativeDivision($divisionCode)) {
            if (in_array((string) $currentSemantic, self::MARKETING_LOCKED_CURRENT_SEMANTICS, true)) {
                return Response::deny('Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.');
            }

            if (! in_array((string) $targetSemantic, self::CREATIVE_ALLOWED_TARGET_SEMANTICS, true)) {
                $targetLabel = ($targetSemantic !== null && $targetSemantic !== '') ? $targetSemantic : 'status tersebut';

                return Response::deny("Anda tidak berwenang mengubah Status Produksi ke {$targetLabel}.");
            }

            return Response::allow();
        }

        return Response::deny('Hanya divisi Creative atau Marketing yang dapat mengubah Status Produksi.');
    }
}
