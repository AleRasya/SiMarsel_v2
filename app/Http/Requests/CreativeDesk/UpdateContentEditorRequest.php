<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Account;
use App\Services\ContentWorkflowService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContentEditorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'editor_account_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                if ($validator->errors()->has('editor_account_id')) {
                    return;
                }

                $editorId = (int) $this->input('editor_account_id');
                $account = Account::query()->with('division')->find($editorId);

                if ($account === null) {
                    $validator->errors()->add('editor_account_id', 'Akun Editor tidak ditemukan.');

                    return;
                }

                if (! $account->is_active) {
                    $validator->errors()->add('editor_account_id', 'Akun Editor tidak aktif dan tidak dapat ditugaskan.');

                    return;
                }

                if (! $workflowService->isEligibleEditorAccount($account)) {
                    $validator->errors()->add('editor_account_id', 'Akun Editor harus berasal dari divisi Marketing atau Creative.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'editor_account_id.required' => 'Editor wajib dipilih.',
            'editor_account_id.integer' => 'ID Editor tidak valid.',
            'editor_account_id.min' => 'ID Editor tidak valid.',
        ];
    }
}
