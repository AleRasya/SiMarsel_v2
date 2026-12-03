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
            'editor_account_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                if ($validator->errors()->has('editor_account_id')) {
                    return;
                }

                if ($this->input('editor_account_id') === null) {
                    if (! $this->hasExplicitJsonNullEditor()) {
                        $validator->errors()->add('editor_account_id', 'ID Editor tidak valid.');
                    }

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
            'editor_account_id.present' => 'Field editor_account_id wajib disertakan.',
            'editor_account_id.integer' => 'ID Editor tidak valid.',
            'editor_account_id.min' => 'ID Editor tidak valid.',
        ];
    }

    // TrimStrings and ConvertEmptyStringsToNull turn blank strings into null before validation;
    // allow unassign only when the raw JSON body explicitly sends "editor_account_id": null.
    private function hasExplicitJsonNullEditor(): bool
    {
        if (! $this->isJson()) {
            return false;
        }

        $rawPayload = json_decode($this->getContent(), true);

        return is_array($rawPayload)
            && array_key_exists('editor_account_id', $rawPayload)
            && $rawPayload['editor_account_id'] === null;
    }
}
