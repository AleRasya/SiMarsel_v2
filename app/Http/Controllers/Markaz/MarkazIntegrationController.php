<?php

namespace App\Http\Controllers\Markaz;

use App\Http\Controllers\Controller;
use App\Http\Requests\Markaz\MarkazMonitoringRequest;
use App\Http\Requests\Markaz\MarkazRequestListRequest;
use App\Http\Requests\Markaz\MarkazResyncRequest;
use App\Http\Requests\Markaz\MarkazTokenRequest;
use App\Http\Resources\MarkazSyncLogResource;
use App\Http\Resources\MarkazSyncRequestResource;
use App\Models\MarkazSyncRequest;
use App\Models\Platform;
use App\Services\Markaz\MarkazIntegrationService;
use App\Services\Markaz\MarkazManualRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MarkazIntegrationController extends Controller
{
    public function __construct(private readonly MarkazIntegrationService $integration, private readonly MarkazManualRequestService $manualRequests) {}

    public function index(MarkazMonitoringRequest $request): AnonymousResourceCollection
    {
        return MarkazSyncLogResource::collection($this->integration->monitoring($request->validated()))->additional([
            'integration' => $this->integration->tokenStatus(), 'queue' => $this->integration->queueStatus(),
            'platforms' => Platform::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function token(MarkazTokenRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->integration->replaceToken($data['token'], $data['expires_at'], (int) $data['platform_id']);

        return response()->json(['message' => 'Koneksi berhasil. Token baru sudah disimpan.', 'integration' => $this->integration->tokenStatus()]);
    }

    public function resync(MarkazResyncRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['message' => 'Permintaan diproses melalui antrean. Pantau progresnya pada daftar permintaan.',
            ...$this->integration->enqueueResync((int) $data['platform_id'], $data['dataset'], $data['date_from'], $data['date_to'], $request->user()->id)], 202);
    }

    private function requestsQuery(): Builder
    {
        return MarkazSyncRequest::with(['platform:id,name', 'requester:id,fullname'])->withCount(['units',
            'units as succeeded_count' => fn ($query) => $query->where('status', 'success'),
            'units as failed_count' => fn ($query) => $query->where('status', 'failed')]);
    }

    public function requests(MarkazRequestListRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        // The list is what the form checks for an active request, so it must not wait for a stopped scheduler.
        $this->manualRequests->expire();

        return MarkazSyncRequestResource::collection($this->requestsQuery()
            ->when($filters['platform_id'] ?? null, fn ($query, $id) => $query->where('platform_id', $id))
            ->latest('id')->paginate(10))->additional(['active_requests' => MarkazSyncRequestResource::collection(
                $this->requestsQuery()->whereIn('status', MarkazSyncRequest::ACTIVE_STATUSES)->get())]);
    }

    public function requestDetails(MarkazSyncRequest $syncRequest): MarkazSyncRequestResource
    {
        $this->manualRequests->expire();

        return new MarkazSyncRequestResource($this->requestsQuery()->with(['units.logs.platform'])->findOrFail($syncRequest->id));
    }
}
