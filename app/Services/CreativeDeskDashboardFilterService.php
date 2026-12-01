<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardFilterService
{
    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Master filter options and default Asia/Jakarta period for the CreativeDesk Dashboard.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'apps' => $this->repository->appOptions()
                ->map(fn (object $option) => [
                    'id' => (string) $option->id,
                    'label' => (string) $option->label,
                    'category' => $option->category !== null ? (string) $option->category : null,
                    'sort' => (int) $option->sort,
                    'archived' => (bool) $option->archived,
                ])
                ->values()
                ->all(),
            'types' => CreativeDeskDashboardFilter::CONTENT_TYPES,
            'statuses' => $this->repository->statusOptions()
                ->map(fn (object $option) => [
                    'id' => (string) $option->id,
                    'label' => (string) $option->label,
                    'semantic' => (string) $option->semantic,
                    'sort' => (int) $option->sort,
                    'archived' => (bool) $option->archived,
                ])
                ->values()
                ->all(),
            'status_label' => CreativeDeskDashboardFilter::STATUS_UI_LABEL,
            'divisions' => $this->repository->divisions()
                ->map(fn (object $division) => [
                    'id' => (int) $division->id,
                    'code_division' => (string) $division->code_division,
                    'name' => (string) $division->name,
                ])
                ->values()
                ->all(),
            'editors' => $this->repository->editorOptions()
                ->map(fn (object $editor) => [
                    'id' => (int) $editor->id,
                    'fullname' => (string) $editor->fullname,
                    'username' => (string) $editor->username,
                    'is_active' => (bool) $editor->is_active,
                    'division_id' => $editor->division_id !== null ? (int) $editor->division_id : null,
                    'division' => $editor->division_id !== null ? [
                        'id' => (int) $editor->division_id,
                        'code_division' => (string) $editor->division_code,
                        'name' => (string) $editor->division_name,
                    ] : null,
                ])
                ->values()
                ->all(),
            'defaults' => CreativeDeskDashboardFilter::currentMonth()->periodToArray(),
        ];
    }
}
