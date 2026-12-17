<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Option;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateContentTalentStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('updateTalent', $this->route('content'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'talent_status' => ['present', 'nullable', 'string', 'max:64'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('talent_status')) {
                    return;
                }

                $statusId = $this->input('talent_status');

                if ($statusId === null) {
                    if (! $this->hasExplicitJsonNullTalentStatus()) {
                        $validator->errors()->add('talent_status', 'Status Talent tidak valid; pilih opsi Status Talent aktif atau kirim null secara eksplisit.');
                    }

                    return;
                }

                $exists = Option::query()
                    ->where('id', $statusId)
                    ->where('key', 'talent')
                    ->where('archived', false)
                    ->value('id') === $statusId;

                if (! $exists) {
                    $validator->errors()->add('talent_status', 'Status Talent tidak valid; pilih opsi Status Talent aktif yang tersedia.');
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
            'talent_status.present' => 'Field talent_status wajib disertakan.',
            'talent_status.string' => 'Status Talent harus berupa ID opsi yang valid.',
            'talent_status.max' => 'ID Status Talent terlalu panjang.',
        ];
    }

    // TrimStrings and ConvertEmptyStringsToNull turn blank strings into null before validation;
    // allow clearing only when the raw JSON body explicitly sends "talent_status": null.
    private function hasExplicitJsonNullTalentStatus(): bool
    {
        if (! $this->isJson()) {
            return false;
        }

        $rawPayload = json_decode($this->getContent(), true);

        return is_array($rawPayload)
            && array_key_exists('talent_status', $rawPayload)
            && $rawPayload['talent_status'] === null;
    }
}
