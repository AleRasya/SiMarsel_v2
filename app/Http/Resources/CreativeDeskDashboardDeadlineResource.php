<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreativeDeskDashboardDeadlineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'filter' => $this->resource['filter'],
            'today' => $this->resource['today'],
            'timezone' => $this->resource['timezone'],
            'upcoming_days' => $this->resource['upcoming_days'],
            'categories' => $this->resource['categories'],
        ];
    }
}
