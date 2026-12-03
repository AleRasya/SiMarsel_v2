<?php

namespace App\Http\Resources;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Account
 */
class ContentEditorCandidateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fullname' => $this->fullname,
            'username' => $this->username,
            'is_active' => (bool) $this->is_active,
            'division_id' => $this->division_id,
            'division' => $this->division !== null ? [
                'id' => $this->division->id,
                'code_division' => $this->division->code_division,
                'name' => $this->division->name,
            ] : null,
        ];
    }
}
