<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarkazSyncRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'platform_id' => $this->platform_id, 'platform' => $this->platform->name,
            'requested_by' => $this->requester?->fullname ?? 'Akun sudah dihapus', 'dataset' => $this->dataset,
            'date_from' => $this->date_from->toDateString(), 'date_to' => $this->date_to->toDateString(),
            'cycle_at' => $this->cycle_at->toIso8601String(), 'created_at' => $this->created_at->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(), 'finished_at' => $this->finished_at?->toIso8601String(),
            'status' => $this->status, 'expired' => $this->expired_at !== null, 'total' => $this->units_count, 'succeeded' => $this->succeeded_count, 'failed' => $this->failed_count,
            'units' => $this->whenLoaded('units', fn () => $this->units->map(fn ($unit) => [
                'id' => $unit->id, 'dataset' => $unit->dataset, 'date_from' => $unit->date_from->toDateString(), 'date_to' => $unit->date_to->toDateString(),
                'status' => $unit->status, 'dispatched_at' => $unit->dispatched_at?->toIso8601String(),
                'started_at' => $unit->started_at?->toIso8601String(), 'finished_at' => $unit->finished_at?->toIso8601String(),
                'logs' => MarkazSyncLogResource::collection($unit->logs),
            ]))];
    }
}
