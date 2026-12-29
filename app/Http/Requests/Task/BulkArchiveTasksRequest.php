<?php

namespace App\Http\Requests\Task;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BulkArchiveTasksRequest extends FormRequest
{
    public const MAX_TASKS = 100;

    /**
     * Whether the account may archive each task is decided per task by TaskService.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every task comes with the version the selection was based on.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tasks' => ['required', 'array', 'min:1', 'max:'.self::MAX_TASKS],
            'tasks.*.id' => ['required', 'integer', 'distinct'],
            'tasks.*.version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tasks.required' => 'Pilih minimal satu tugas untuk diarsipkan.',
            'tasks.array' => 'Daftar tugas tidak valid.',
            'tasks.min' => 'Pilih minimal satu tugas untuk diarsipkan.',
            'tasks.max' => 'Maksimal :max tugas dapat diarsipkan sekaligus.',
            'tasks.*.id.required' => 'ID tugas wajib dikirim.',
            'tasks.*.id.integer' => 'ID tugas tidak valid.',
            'tasks.*.id.distinct' => 'Tugas yang sama dipilih lebih dari sekali.',
            'tasks.*.version.required' => 'Versi tugas wajib dikirim. Muat ulang daftar tugas.',
            'tasks.*.version.integer' => 'Versi tugas tidak valid. Muat ulang daftar tugas.',
            'tasks.*.version.min' => 'Versi tugas tidak valid. Muat ulang daftar tugas.',
        ];
    }
}
