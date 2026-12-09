<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\UpsertIndividualTargetRequest;
use App\Http\Requests\CreativeDesk\UpsertSharedTargetRequest;
use App\Services\CreativeDeskTargetService;
use Illuminate\Http\JsonResponse;

class CreativeDeskTargetController extends Controller
{
    public function __construct(private CreativeDeskTargetService $targetService) {}

    public function upsertShared(UpsertSharedTargetRequest $request): JsonResponse
    {
        return response()->json(
            $this->targetService->upsertSharedTarget($request->validated()),
            200,
        );
    }

    public function upsertIndividual(UpsertIndividualTargetRequest $request): JsonResponse
    {
        return response()->json(
            $this->targetService->upsertIndividualTarget($request->validated(), $request->user()),
            200,
        );
    }
}
