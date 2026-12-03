<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\PerformanceFilterRequest;
use App\Services\PlatformContributionService;
use Illuminate\Http\JsonResponse;

class PlatformContributionController extends Controller
{
    public function __construct(private PlatformContributionService $platformContributionService) {}

    public function transactionMetrics(PerformanceFilterRequest $request): JsonResponse
    {
        // The dashboard dataset requires the resolved period selected by a preset.
        $request->validate(['preset' => ['required']]);

        return response()->json(['data' => $this->platformContributionService->transactionMetrics($request->filter())]);
    }
}
