<?php

namespace App\Http\Resources;

use App\Models\Content;
use App\Models\Option;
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
            'app' => $this->app,
            'app_option' => $this->formatOption($this->appOption),
            'type' => $this->type,
            'type_no' => $this->type_no,
            'created_date' => $this->created_date?->toDateString(),
            'upload_date' => $this->upload_date?->toDateString(),
            'script_status' => $this->script_status,
            'script_status_option' => $this->formatOption($this->scriptStatusOption),
            'talent_status' => $this->talent_status,
            'talent_status_option' => $this->formatOption($this->talentStatusOption),
            'talent_name' => $this->talent_name,
            'talent' => $this->talentNameOption !== null ? [
                'id' => $this->talentNameOption->id,
                'label' => $this->talentNameOption->label,
            ] : null,
            'creative_status' => $this->creative_status,
            'status_label' => CreativeDeskDashboardFilter::STATUS_UI_LABEL,
            'creative_status_option' => $this->formatOption($this->creativeStatusOption),
            'qc_status' => $this->qc_status,
            'qc_status_option' => $this->formatOption($this->qcStatusOption),
            'priority' => $this->priority,
            'link' => $this->link,
            'link_at' => $this->link_at?->toIso8601String(),
            'notes' => $this->notes,
            'sheet' => $this->sheet,
            'marketing_user_id' => $this->marketing_user_id,
            'editor_account_id' => $this->editor_account_id,
            'editor_label' => $this->editor?->fullname ?? 'Belum ada Editor',
            'editor' => $this->editor !== null ? [
                'id' => $this->editor->id,
                'fullname' => $this->editor->fullname,
                'username' => $this->editor->username,
                'is_active' => (bool) $this->editor->is_active,
                'division_id' => $this->editor->division_id,
                'division' => $this->editor->division !== null ? [
                    'id' => $this->editor->division->id,
                    'code_division' => $this->editor->division->code_division,
                    'name' => $this->editor->division->name,
                ] : null,
            ] : null,
            'creative_done_at' => $this->creative_done_at?->toIso8601String(),
            'published_url' => $this->published_url,
            'published_date' => $this->published_date?->toDateString(),
            'published_by' => $this->published_by,
            'archived' => (bool) $this->archived,
            'revision' => (int) $this->revision,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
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
