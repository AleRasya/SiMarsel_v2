<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreativeDeskDashboardFilterOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'platforms' => $this->resource['platforms'],
            'types' => $this->resource['types'],
            'statuses' => $this->resource['statuses'],
            'status_label' => $this->resource['status_label'],
            'talents' => $this->resource['talents'],
            'talent_statuses' => $this->resource['talent_statuses'],
            'divisions' => $this->resource['divisions'],
            'pics' => $this->resource['pics'],
            'defaults' => $this->resource['defaults'],
        ];
    }
}
