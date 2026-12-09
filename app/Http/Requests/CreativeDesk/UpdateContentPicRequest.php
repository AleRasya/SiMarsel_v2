<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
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
            'pic_division_id' => ['present', 'nullable', 'integer', 'min:1'],
            'pic_account_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                $division = null;

                if (! $validator->errors()->has('pic_division_id')) {
                    if ($this->input('pic_division_id') === null) {
                        if (! $this->hasExplicitJsonNull('pic_division_id')) {
                            $validator->errors()->add('pic_division_id', 'ID divisi PIC tidak valid.');
                        }
                    } else {
                        $division = Division::query()->find((int) $this->input('pic_division_id'));

                        if ($division === null) {
                            $validator->errors()->add('pic_division_id', 'Divisi PIC tidak ditemukan.');
                        } elseif (! $workflowService->isEligiblePicDivision($division)) {
                            $validator->errors()->add('pic_division_id', 'Divisi PIC harus berasal dari divisi Marketing atau Creative.');
                        }
                    }
                }

                if ($validator->errors()->has('pic_account_id')) {
                    return;
                }

                if ($this->input('pic_account_id') === null) {
                    if (! $this->hasExplicitJsonNull('pic_account_id')) {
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

                    return;
                }

                if ($this->input('pic_division_id') === null) {
                    if (! $validator->errors()->has('pic_division_id')) {
                        $validator->errors()->add('pic_division_id', 'Divisi PIC wajib dipilih saat menugaskan PIC Produksi.');
                    }

                    return;
                }

                if (! $validator->errors()->has('pic_division_id') && $division !== null && $account->division_id !== $division->id) {
                    $validator->errors()->add('pic_account_id', 'PIC Produksi harus berasal dari divisi yang dipilih.');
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
            'pic_division_id.present' => 'Field pic_division_id wajib disertakan.',
            'pic_division_id.integer' => 'ID divisi PIC tidak valid.',
            'pic_division_id.min' => 'ID divisi PIC tidak valid.',
            'pic_account_id.present' => 'Field pic_account_id wajib disertakan.',
            'pic_account_id.integer' => 'ID PIC Produksi tidak valid.',
            'pic_account_id.min' => 'ID PIC Produksi tidak valid.',
        ];
    }

    // TrimStrings and ConvertEmptyStringsToNull turn blank strings into null before validation;
    // allow unassign only when the raw JSON body explicitly sends the field with JSON null.
    private function hasExplicitJsonNull(string $field): bool
    {
        if (! $this->isJson()) {
            return false;
        }

        $rawPayload = json_decode($this->getContent(), true);

        return is_array($rawPayload)
            && array_key_exists($field, $rawPayload)
            && $rawPayload[$field] === null;
    }
}
