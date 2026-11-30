<?php

namespace App\Http\Requests\Markaz;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkazMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-markaz-integration') ?? false;
    }

    public function rules(): array
    {
        return [
            'platform_id' => ['nullable', 'integer', 'exists:platforms,id'],
            'dataset' => ['nullable', Rule::in(['transaction', 'downloader'])],
            'status' => ['nullable', Rule::in(['running', 'success', 'partial', 'failed'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
