<?php

namespace App\Http\Resources;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Policies\ContentPolicy;
use App\Support\ContentHistoryPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Content
 */
class ContentWorkflowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $picNames = $this->picNames($this->events);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'archived' => (bool) $this->archived,
            'marketing_user_id' => $this->marketing_user_id,
            'marketing_user' => $this->marketingUser !== null ? [
                'id' => $this->marketingUser->id,
                'fullname' => $this->marketingUser->fullname,
                'username' => $this->marketingUser->username,
                'is_active' => (bool) $this->marketingUser->is_active,
            ] : null,
            'marketing_label' => $this->marketingUser?->fullname ?? 'Belum ditugaskan',
            'abilities' => $request->user() !== null
                ? (new ContentPolicy)->abilities($request->user(), $this->resource)
                : [],
            'pic_division_id' => $this->pic_division_id,
            'pic_division' => $this->picDivision !== null ? [
                'id' => $this->picDivision->id,
                'code_division' => $this->picDivision->code_division,
                'name' => $this->picDivision->name,
            ] : null,
            'pic_account_id' => $this->pic_account_id,
            'pic_label' => $this->pic?->fullname ?? 'Belum ada PIC Produksi',
            'pic' => $this->pic !== null ? [
                'id' => $this->pic->id,
                'fullname' => $this->pic->fullname,
                'username' => $this->pic->username,
                'is_active' => (bool) $this->pic->is_active,
                'division_id' => $this->pic->division_id,
                'division' => $this->pic->division !== null ? [
                    'id' => $this->pic->division->id,
                    'code_division' => $this->pic->division->code_division,
                    'name' => $this->pic->division->name,
                ] : null,
            ] : null,
            'talent_name' => $this->talent_name,
            'talent' => $this->talentNameOption !== null ? [
                'id' => $this->talentNameOption->id,
                'label' => $this->talentNameOption->label,
            ] : null,
            'talent_status' => $this->talent_status,
            'talent_status_option' => $this->talentStatusOption !== null ? [
                'id' => $this->talentStatusOption->id,
                'label' => $this->talentStatusOption->label,
                'semantic' => $this->talentStatusOption->semantic,
            ] : null,
            'link' => $this->link,
            'link_at' => $this->link_at?->toIso8601String(),
            'upload_date' => $this->upload_date?->toDateString(),
            'production_start_date' => $this->production_start_date?->toDateString(),
            'script_due_date' => $this->scriptDueDate(),
            'script_late' => $this->isScriptLate(),
            'production_status' => $this->production_status,
            'production_done_at' => $this->production_done_at?->toIso8601String(),
            'published_date' => $this->published_date?->toDateString(),
            'published_by' => $this->publisher !== null ? [
                'id' => $this->publisher->id,
                'fullname' => $this->publisher->fullname,
                'username' => $this->publisher->username,
                'is_active' => (bool) $this->publisher->is_active,
            ] : null,
            'status_label' => 'Status Produksi',
            'production_status_option' => $this->productionStatusOption !== null ? [
                'id' => $this->productionStatusOption->id,
                'label' => $this->productionStatusOption->label,
                'semantic' => $this->productionStatusOption->semantic,
            ] : null,
            'change_history' => $this->relationLoaded('changeEvents')
                ? ContentHistoryPresenter::changes($this->getRelation('changeEvents'))
                : [],
            'assignment_history' => $this->events->map(fn (ContentEvent $event) => [
                'id' => $event->id,
                'field' => $event->field,
                'from_value' => $event->from_value,
                'to_value' => $event->to_value,
                // Names come from the server so an account deactivated since still shows by name.
                'from_label' => $picNames[$event->from_value] ?? null,
                'to_label' => $picNames[$event->to_value] ?? null,
                'user_id' => $event->user_id,
                'actor_fullname' => $event->actor?->fullname,
                'at' => $event->at?->toIso8601String(),
            ])->values()->all(),
            'deadline_history' => $this->relationLoaded('deadlineEvents')
                ? $this->getRelation('deadlineEvents')->map(fn (ContentEvent $event) => [
                    'id' => $event->id,
                    'field' => $event->field,
                    'from_value' => $event->from_value,
                    'to_value' => $event->to_value,
                    'reason' => $event->reason,
                    'is_initial' => $event->from_value === null,
                    'user_id' => $event->user_id,
                    'actor_fullname' => $event->actor?->fullname,
                    'at' => $event->at?->toIso8601String(),
                ])->values()->all()
                : [],
            'production_status_history' => $this->relationLoaded('productionStatusEvents')
                ? $this->getRelation('productionStatusEvents')->map(fn (ContentEvent $event) => [
                    'id' => $event->id,
                    'field' => $event->field,
                    'from_value' => $event->from_value,
                    'to_value' => $event->to_value,
                    'user_id' => $event->user_id,
                    'actor_fullname' => $event->actor?->fullname,
                    'at' => $event->at?->toIso8601String(),
                ])->values()->all()
                : [],
            'published_date_history' => $this->relationLoaded('publishedDateEvents')
                ? $this->getRelation('publishedDateEvents')->map(fn (ContentEvent $event) => [
                    'id' => $event->id,
                    'field' => $event->field,
                    'from_value' => $event->from_value,
                    'to_value' => $event->to_value,
                    'user_id' => $event->user_id,
                    'actor_fullname' => $event->actor?->fullname,
                    'at' => $event->at?->toIso8601String(),
                ])->values()->all()
                : [],
        ];
    }

    /**
     * @param  Collection<int, ContentEvent>  $events
     * @return array<string, string>
     */
    private function picNames(Collection $events): array
    {
        $ids = $events->flatMap(fn (ContentEvent $event) => [$event->from_value, $event->to_value])->filter()->unique();

        return Account::query()->whereIn('id', $ids)->pluck('fullname', 'id')->all();
    }
}
