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
            'apps' => $this->resource['apps'],
            'types' => $this->resource['types'],
            'statuses' => $this->resource['statuses'],
            'status_label' => $this->resource['status_label'],
            'divisions' => $this->resource['divisions'],
            'editors' => $this->resource['editors'],
            'defaults' => $this->resource['defaults'],
        ];
    }
}
