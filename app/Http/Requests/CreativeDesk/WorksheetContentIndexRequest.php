<?php

namespace App\Http\Requests\CreativeDesk;

use Illuminate\Contracts\Validation\ValidationRule;

class WorksheetContentIndexRequest extends CreativeDeskDashboardFilterRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Reuse the shared SAV-16 filter contract and add standard pagination parameters.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'per_page' => ['nullable', 'integer', 'between:1,'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        return $perPage !== null ? (int) $perPage : self::DEFAULT_PER_PAGE;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'per_page.between' => ':attribute harus antara 1 sampai :max.',
            'page.min' => ':attribute minimal 1.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'per_page' => 'Jumlah per halaman',
            'page' => 'Halaman',
        ];
    }
}
