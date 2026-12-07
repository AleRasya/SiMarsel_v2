<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Account;
use App\Services\ContentWorkflowService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContentPicRequest extends FormRequest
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
            'pic_account_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                if ($validator->errors()->has('pic_account_id')) {
                    return;
                }

                if ($this->input('pic_account_id') === null) {
                    if (! $this->hasExplicitJsonNullPic()) {
                        $validator->errors()->add('pic_account_id', 'ID PIC Produksi tidak valid.');
                    }

                    return;
                }

                $picId = (int) $this->input('pic_account_id');
                $account = Account::query()->with('division')->find($picId);

                if ($account === null) {
                    $validator->errors()->add('pic_account_id', 'Akun PIC Produksi tidak ditemukan.');

                    return;
                }

                if (! $account->is_active) {
                    $validator->errors()->add('pic_account_id', 'Akun PIC Produksi tidak aktif dan tidak dapat ditugaskan.');

                    return;
                }

                if (! $workflowService->isEligiblePicAccount($account)) {
                    $validator->errors()->add('pic_account_id', 'Akun PIC Produksi harus berasal dari divisi Marketing atau Creative.');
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
            'pic_account_id.present' => 'Field pic_account_id wajib disertakan.',
            'pic_account_id.integer' => 'ID PIC Produksi tidak valid.',
            'pic_account_id.min' => 'ID PIC Produksi tidak valid.',
        ];
    }

    // TrimStrings and ConvertEmptyStringsToNull turn blank strings into null before validation;
    // allow unassign only when the raw JSON body explicitly sends "pic_account_id": null.
    private function hasExplicitJsonNullPic(): bool
    {
        if (! $this->isJson()) {
            return false;
        }

        $rawPayload = json_decode($this->getContent(), true);

        return is_array($rawPayload)
            && array_key_exists('pic_account_id', $rawPayload)
            && $rawPayload['pic_account_id'] === null;
    }
}
