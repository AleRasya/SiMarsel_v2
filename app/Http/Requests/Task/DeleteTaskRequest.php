<?php

namespace App\Http\Requests\Task;

use App\Enums\TaskStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeleteTaskRequest extends FormRequest
{
    /**
     * Authorization is handled by TaskPolicy on the route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * version is the task version the deletion was based on, so a task changed by someone else is not deleted blind.
     * Deleting a Done task needs a reason, from every role; any other task is deleted without one.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isDone = $this->route('task')?->status === TaskStatus::Done;

        return [
            'version' => ['required', 'integer', 'min:1'],
            'reason' => [Rule::requiredIf($isDone), 'nullable', 'string', 'max:'.ReopenTaskRequest::REASON_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version.required' => 'Versi tugas wajib dikirim. Muat ulang detail tugas.',
            'version.integer' => 'Versi tugas tidak valid. Muat ulang detail tugas.',
            'version.min' => 'Versi tugas tidak valid. Muat ulang detail tugas.',
            'reason.required' => 'Alasan penghapusan wajib diisi untuk tugas yang sudah selesai.',
            'reason.string' => 'Alasan penghapusan harus berupa teks.',
            'reason.max' => 'Alasan penghapusan maksimal :max karakter.',
        ];
    }
}
