<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DivisionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code_division' => $this->code_division,
            'name' => $this->name,
            'accounts_count' => $this->whenCounted('accounts'),
            'trashed_tasks_count' => $this->whenCounted('trashed_tasks'),
        ];
    }
}
