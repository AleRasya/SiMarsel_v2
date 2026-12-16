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
            'talents' => $this->repository->talentOptions()
                ->map(fn (object $option) => [
                    'id' => (string) $option->id,
                    'label' => (string) $option->label,
                    'sort' => (int) $option->sort,
                    'archived' => (bool) $option->archived,
                ])
                ->values()
                ->all(),
            'talent_statuses' => $this->repository->talentStatusOptions()
                ->map(fn (object $option) => [
                    'id' => (string) $option->id,
                    'label' => (string) $option->label,
                    'semantic' => (string) $option->semantic,
                    'sort' => (int) $option->sort,
                    'archived' => (bool) $option->archived,
                ])
                ->values()
                ->all(),
            'divisions' => $this->repository->divisions()
                ->map(fn (object $division) => [
                    'id' => (int) $division->id,
                    'code_division' => (string) $division->code_division,
                    'name' => (string) $division->name,
                ])
                ->values()
                ->all(),
            'pics' => $this->repository->picOptions()
                ->map(fn (object $pic) => [
                    'id' => (int) $pic->id,
                    'fullname' => (string) $pic->fullname,
                    'username' => (string) $pic->username,
                    'is_active' => (bool) $pic->is_active,
                    'division_id' => $pic->division_id !== null ? (int) $pic->division_id : null,
                    'division' => $pic->division_id !== null ? [
                        'id' => (int) $pic->division_id,
                        'code_division' => (string) $pic->division_code,
                        'name' => (string) $pic->division_name,
                    ] : null,
                ])
                ->values()
                ->all(),
            'defaults' => CreativeDeskDashboardFilter::currentMonth()->periodToArray(),
        ];
    }
}
