<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest;
use App\Http\Resources\CreativeDeskDashboardKpiResource;
use App\Services\CreativeDeskDashboardKpiService;

class CreativeDeskDashboardKpiController extends Controller
{
    public function __construct(private CreativeDeskDashboardKpiService $kpiService) {}

    public function __invoke(CreativeDeskDashboardFilterRequest $request): CreativeDeskDashboardKpiResource
    {
        return CreativeDeskDashboardKpiResource::make(
            $this->kpiService->summarize($request->filter()),
        );
    }
}
