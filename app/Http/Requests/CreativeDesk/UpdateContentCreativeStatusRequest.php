<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Option;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContentCreativeStatusRequest extends FormRequest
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
            'creative_status' => ['required', 'string', 'max:64'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('creative_status')) {
                    return;
                }

                $statusId = (string) $this->input('creative_status');

                $exists = Option::query()
                    ->where('id', $statusId)
                    ->where('key', 'creative')
                    ->where('archived', false)
                    ->exists();

                if (! $exists) {
                    $validator->errors()->add('creative_status', 'Status Produksi tidak valid; pilih opsi Status Produksi aktif yang tersedia.');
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
            'creative_status.required' => 'Status Produksi wajib diisi.',
            'creative_status.string' => 'Status Produksi harus berupa ID opsi yang valid.',
            'creative_status.max' => 'ID Status Produksi terlalu panjang.',
        ];
    }
}
