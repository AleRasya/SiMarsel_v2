<?php

namespace App\Http\Resources;

use App\Enums\TaskStatus;
use App\Models\TaskRequest;
use App\Services\TaskEvidenceService;
use Illuminate\Http\Request;

class TaskDetailResource extends TaskResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->isSummaryFor($request)) {
            return parent::toArray($request);
        }

        $editableFields = $this->resource->editableFieldsFor($request->user());

        return [
            ...parent::toArray($request),
            'division' => [
                'id' => $this->division->id,
                'code_division' => $this->division->code_division,
                'name' => $this->division->name,
            ],
            'description' => $this->description,
            'category' => $this->category ? [
                'id' => $this->category->id,
                'code' => $this->category->code,
                'name' => $this->category->name,
                'description' => $this->category->description,
                'is_active' => $this->category->is_active,
                'is_deleted' => $this->category->trashed(),
            ] : null,
            'category_other_description' => $this->category_other_description,
            'platform' => $this->platform ? [
                'id' => $this->platform->id,
                'name' => $this->platform->name,
            ] : null,
            'creator' => $this->creator ? [
                'id' => $this->creator->id,
                'fullname' => $this->creator->fullname,
            ] : null,
            'assignments' => TaskAssignmentResource::collection($this->whenLoaded('assignments', fn () => $this->assignments, [])),
            'evidence' => TaskEvidenceResource::collection($this->whenLoaded('evidences', fn () => $this->evidences, [])),
            'history' => TaskActivityResource::collection($this->whenLoaded('activities', fn () => $this->activities, [])),
            'reviews' => TaskReviewResource::collection($this->whenLoaded('reviews', fn () => $this->reviews, [])),
            'last_review' => $this->whenLoaded('reviews', fn () => $this->reviews->isEmpty() ? null : TaskReviewResource::make($this->reviews->first()), null),
            'can_submit_evidence' => $request->user()->can('submitEvidence', $this->resource)
                && TaskEvidenceService::acceptsUploads($this->resource),
            'can_request' => $request->user()->can('requestDivision', $this->resource)
                && $this->resource->assignmentLockFor($request->user()) === null,
            // Pending ones are never cut off; the limit applies to the decided history only.
            'requests' => $this->resource->taskRequests()->with(['account', 'division', 'requester'])->where('status', TaskRequest::PENDING)->latest('id')->get()
                ->concat($this->resource->taskRequests()->with(['account', 'division', 'requester'])->where('status', '!=', TaskRequest::PENDING)->latest('id')->limit(20)->get())
                ->map(fn (TaskRequest $item) => [
                    'id' => $item->id,
                    'type' => $item->type,
                    'summary' => $item->summary(),
                    'status' => $item->status,
                    'status_label' => TaskRequest::STATUS_LABELS[$item->status],
                    'requested_by' => $item->requester?->fullname,
                    'note' => $item->note,
                    'decision_note' => $item->decision_note,
                    'can_decide' => $item->status === TaskRequest::PENDING && $item->decidableBy($request->user()),
                ])
                ->all(),
            'can_comment' => $this->resource->acceptsCommentFrom($request->user()),
            'editable_fields' => $editableFields,
            'next_statuses' => in_array('status', $editableFields, true)
                ? collect($this->resource->nextStatusesFor($request->user()))
                    ->map(fn (TaskStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                    ->all()
                : [],
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
        ];
    }
}
