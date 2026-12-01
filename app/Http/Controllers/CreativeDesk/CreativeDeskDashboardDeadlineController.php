<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest;
use App\Http\Resources\CreativeDeskDashboardDeadlineResource;
use App\Services\CreativeDeskDashboardDeadlineService;

class CreativeDeskDashboardDeadlineController extends Controller
{
    public function __construct(private CreativeDeskDashboardDeadlineService $deadlineService) {}

    public function __invoke(CreativeDeskDashboardFilterRequest $request): CreativeDeskDashboardDeadlineResource
    {
        return CreativeDeskDashboardDeadlineResource::make(
            $this->deadlineService->summary($request->filter()),
        );
    }
}
