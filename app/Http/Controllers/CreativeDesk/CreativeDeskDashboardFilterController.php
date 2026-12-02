<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Resources\CreativeDeskDashboardFilterOptionsResource;
use App\Services\CreativeDeskDashboardFilterService;

class CreativeDeskDashboardFilterController extends Controller
{
    public function __construct(private CreativeDeskDashboardFilterService $filterService) {}

    public function __invoke(): CreativeDeskDashboardFilterOptionsResource
    {
        return CreativeDeskDashboardFilterOptionsResource::make($this->filterService->options());
    }
}
