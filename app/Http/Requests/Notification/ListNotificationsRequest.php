<?php

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;

class ListNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'in:all,unread'],
            'module' => ['sometimes', 'in:all,task,creative_desk,system'],
            'per_page' => ['sometimes', 'integer', 'between:1,30'],
            'cursor' => ['sometimes', 'string'],
            'after_seq' => ['sometimes', 'integer', 'min:0'],
            'severity' => ['sometimes', 'in:action'],
        ];
    }
}
