<?php

namespace App\Http\Resources;

use App\Models\Content;
use App\Models\Option;
use App\Policies\ContentPolicy;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Content
 */
class WorksheetContentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'platform_id' => $this->platform_id,
            'platform' => $this->platform !== null ? [
                'id' => $this->platform->id,
                'slug' => $this->platform->slug,
                'name' => $this->platform->name,
            ] : null,
            'type' => $this->type,
            'type_no' => $this->type_no,
            'created_date' => $this->created_date?->toDateString(),
            'upload_date' => $this->upload_date?->toDateString(),
            'talent_status' => $this->talent_status,
            'talent_status_option' => $this->formatOption($this->talentStatusOption),
            'talent_name' => $this->talent_name,
            'talent' => $this->talentNameOption !== null ? [
                'id' => $this->talentNameOption->id,
                'label' => $this->talentNameOption->label,
            ] : null,
            'production_status' => $this->production_status,
            'status_label' => CreativeDeskDashboardFilter::STATUS_UI_LABEL,
            'production_status_option' => $this->formatOption($this->productionStatusOption),
            'priority' => $this->priority,
            'link' => $this->link,
            'link_at' => $this->link_at?->toIso8601String(),
            'notes' => $this->notes,
            'sheet' => $this->sheet,
            'marketing_user_id' => $this->marketing_user_id,
            'marketing_user' => $this->marketingUser !== null ? [
                'id' => $this->marketingUser->id,
                'fullname' => $this->marketingUser->fullname,
                'username' => $this->marketingUser->username,
                'is_active' => (bool) $this->marketingUser->is_active,
            ] : null,
            'marketing_label' => $this->marketingUser?->fullname ?? 'Belum ditugaskan',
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
            'production_start_date' => $this->production_start_date?->toDateString(),
            'script_due_date' => $this->scriptDueDate(),
            'script_late' => $this->isScriptLate(),
            'production_done_at' => $this->production_done_at?->toIso8601String(),
            'published_url' => $this->published_url,
            'published_date' => $this->published_date?->toDateString(),
            'published_by' => $this->published_by,
            'archived' => (bool) $this->archived,
            'revision' => (int) $this->revision,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'abilities' => $request->user() !== null
                ? (new ContentPolicy)->abilities($request->user(), $this->resource)
                : [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatOption(?Option $option): ?array
    {
        if ($option === null) {
            return null;
        }

        return [
            'id' => $option->id,
            'label' => $option->label,
            'semantic' => $option->semantic,
        ];
    }
}
