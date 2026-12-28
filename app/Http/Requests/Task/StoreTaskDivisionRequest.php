<?php

namespace App\Http\Requests\Task;

use App\Models\TaskRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskDivisionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([TaskRequest::PIC, TaskRequest::FORWARD])],
            'account_id' => ['required_if:type,'.TaskRequest::PIC, 'integer'],
            'division_id' => ['required_if:type,'.TaskRequest::FORWARD, 'integer', Rule::exists('divisions', 'id')],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.required_if' => 'Pilih PIC yang diajukan.',
            'division_id.required_if' => 'Pilih divisi tujuan.',
        ];
    }
}
