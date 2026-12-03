<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest;
use App\Http\Resources\CreativeDeskDashboardProductionQueueResource;
use App\Services\CreativeDeskDashboardProductionQueueService;

class CreativeDeskDashboardProductionQueueController extends Controller
{
    public function __construct(private CreativeDeskDashboardProductionQueueService $productionQueueService) {}

    public function __invoke(CreativeDeskDashboardFilterRequest $request): CreativeDeskDashboardProductionQueueResource
    {
        return CreativeDeskDashboardProductionQueueResource::make(
            $this->productionQueueService->summary($request->filter()),
        );
    }
}
