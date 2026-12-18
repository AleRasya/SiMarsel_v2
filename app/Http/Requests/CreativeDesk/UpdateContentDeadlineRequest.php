<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Content;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateContentDeadlineRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', Content::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'upload_date' => ['required', 'string', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'upload_date.required' => 'Deadline wajib diisi.',
            'upload_date.string' => 'Format deadline harus YYYY-MM-DD.',
            'upload_date.date_format' => 'Format deadline harus YYYY-MM-DD.',
            'reason.string' => 'Alasan perubahan deadline tidak valid.',
            'reason.max' => 'Alasan perubahan deadline maksimal 1000 karakter.',
        ];
    }
}
