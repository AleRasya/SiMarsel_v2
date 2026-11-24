<?php

namespace App\Http\Controllers\Markaz;

use App\Http\Controllers\Controller;
use App\Http\Requests\Markaz\MarkazMonitoringRequest;
use App\Http\Requests\Markaz\MarkazResyncRequest;
use App\Http\Requests\Markaz\MarkazTokenRequest;
use App\Http\Resources\MarkazSyncLogResource;
use App\Models\Platform;
use App\Services\Markaz\MarkazIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MarkazIntegrationController extends Controller
{
    public function __construct(private readonly MarkazIntegrationService $integration) {}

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

        return response()->json(['message' => 'Permintaan diproses melalui antrean. Pantau hasilnya pada riwayat sync.',
            ...$this->integration->enqueueResync((int) $data['platform_id'], $data['dataset'], $data['date_from'], $data['date_to'])], 202);
    }
}
