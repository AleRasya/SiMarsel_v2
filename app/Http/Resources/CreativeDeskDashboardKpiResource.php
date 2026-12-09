<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreativeDeskDashboardKpiResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'filter' => $this->resource['filter'],
            'calendar' => $this->resource['calendar'],
            'divisions' => $this->resource['divisions'],
            'individual' => $this->resource['individual'],
        ];
    }
}
