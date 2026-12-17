<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Option;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateContentTalentRequest extends FormRequest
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
            'talent_name' => ['present', 'nullable', 'string', 'max:64'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('talent_name')) {
                    return;
                }

                $talentId = $this->input('talent_name');

                if ($talentId === null) {
                    return;
                }

                $exists = Option::query()
                    ->where('id', $talentId)
                    ->where('key', 'talentName')
                    ->where('archived', false)
                    ->value('id') === $talentId;

                if (! $exists) {
                    $validator->errors()->add('talent_name', 'Talent tidak valid; pilih opsi Talent aktif yang tersedia.');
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
            'talent_name.present' => 'Field talent_name wajib disertakan.',
            'talent_name.string' => 'Talent harus berupa ID opsi yang valid.',
            'talent_name.max' => 'ID Talent terlalu panjang.',
        ];
    }
}
