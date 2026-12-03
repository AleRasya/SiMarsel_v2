<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\PerformanceFilterRequest;
use App\Http\Resources\PlatformContributionResource;
use App\Services\PlatformContributionService;
use Illuminate\Http\JsonResponse;

class PlatformContributionController extends Controller
{
    public function __construct(private PlatformContributionService $platformContributionService) {}

    /**
     * Uses the same filters as the performance summary so every widget shows the same data.
     */
    public function __invoke(PerformanceFilterRequest $request): PlatformContributionResource
    {
        $contribution = $this->platformContributionService->contribution($request->filter());

        return PlatformContributionResource::make($contribution);
    }

    public function transactionMetrics(PerformanceFilterRequest $request): JsonResponse
    {
        // The dashboard dataset requires the resolved period selected by a preset.
        $request->validate(['preset' => ['required']]);

        return response()->json(['data' => $this->platformContributionService->transactionMetrics($request->filter())]);
    }
}
