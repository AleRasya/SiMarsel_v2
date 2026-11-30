<?php

namespace App\Http\Requests\Markaz;

use Illuminate\Foundation\Http\FormRequest;

class MarkazRequestListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-markaz-integration') ?? false;
    }

    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'between:1,100000'], 'platform_id' => ['nullable', 'integer', 'exists:platforms,id']];
    }
}
