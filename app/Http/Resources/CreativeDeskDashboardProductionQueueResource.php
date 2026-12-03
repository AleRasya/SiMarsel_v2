<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreativeDeskDashboardProductionQueueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'filter' => $this->resource['filter'],
            'date_basis' => $this->resource['date_basis'],
            'date_basis_fallback' => $this->resource['date_basis_fallback'],
            'total' => $this->resource['total'],
            'mapped_total' => $this->resource['mapped_total'],
            'unmapped_count' => $this->resource['unmapped_count'],
            'groups' => $this->resource['groups'],
        ];
    }
}
