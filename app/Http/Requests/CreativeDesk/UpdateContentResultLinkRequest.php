<?php

namespace App\Http\Requests\CreativeDesk;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateContentResultLinkRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateResultLink', $this->route('content'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('link'))) {
            $this->merge([
                'link' => trim($this->input('link')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'link' => ['required', 'string', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'link.required' => 'Link Hasil wajib diisi.',
            'link.string' => 'Link Hasil tidak valid.',
            'link.url' => 'Link Hasil harus berupa URL http atau https yang valid.',
            'link.max' => 'Link Hasil maksimal 2048 karakter.',
        ];
    }
}
