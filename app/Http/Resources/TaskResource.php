<?php

namespace App\Http\Resources;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->isSummaryFor($request)) {
            return $this->summary();
        }

        return [
            'id' => $this->id,
            'title' => $this->title,
            'division' => [
                'code_division' => $this->division->code_division,
                'name' => $this->division->name,
            ],
            'pics' => $this->pics->map(fn (Account $pic) => ['id' => $pic->id, 'fullname' => $pic->fullname])->values()->all(),
            'priority' => $this->priority->value,
            'status' => $this->status->value,
            'start_date' => $this->start_date?->toDateString(),
            'deadline' => $this->deadline?->toDateString(),
            'requires_review' => $this->requires_review,
            'evidence_required' => $this->evidence_required,
            'evidence_count' => $this->whenCounted('evidences'),
            'comment_count' => $this->whenCounted('comments'),
            'activity_count' => $this->whenCounted('activities'),
            'can_view_detail' => $request->user()->can('viewDetail', $this->resource),
            'can_edit' => $request->user()->can('update', $this->resource),
            'can_change_status' => $this->resource->nextStatusesFor($request->user()) !== [],
            'can_review' => $this->resource->awaitsDecisionFrom($request->user()),
            'can_approve' => $this->resource->awaitsDecisionFrom($request->user()) && ! $this->resource->hasBeenPic($request->user()),
            'can_assign' => $this->resource->assignmentLockFor($request->user()) === null,
            'can_delete' => $this->resource->deletableBy($request->user()),
            'can_reopen' => $this->resource->reopenableBy($request->user()),
            'can_archive' => $this->resource->archivableBy($request->user()),
            'can_unarchive' => $this->resource->unarchivableBy($request->user()),
            'archived_at' => $this->archived_at?->toIso8601ZuluString(),
            'version' => $this->version,
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }

    protected function isSummaryFor(Request $request): bool
    {
        return ! $this->resource->detailVisibleTo($request->user());
    }

    /**
     * All a Freelance who is not an active PIC gets: title, owning division, status, and deadline.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'division' => [
                'code_division' => $this->division->code_division,
                'name' => $this->division->name,
            ],
            'status' => $this->status->value,
            'deadline' => $this->deadline?->toDateString(),
            'is_summary' => true,
            'can_view_detail' => false,
            'can_edit' => false,
            'can_change_status' => false,
            'can_review' => false,
            'can_assign' => false,
            'can_delete' => false,
        ];
    }
}
