<?php

namespace App\Http\Requests\Markaz;

use Illuminate\Foundation\Http\FormRequest;

class MarkazTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-markaz-integration') ?? false;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:8192', 'regex:/\A[^\r\n]+\z/'],
            'expires_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'platform_id' => ['required', 'integer', 'exists:platforms,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'token.required' => 'Masukkan token baru dari Markaz.',
            'token.regex' => 'Token harus ditulis dalam satu baris.',
            'token.max' => 'Token maksimal 8192 karakter.',
            'expires_at.required' => 'Isi tanggal kedaluwarsa token.',
            'expires_at.date_format' => 'Gunakan tanggal kedaluwarsa yang valid.',
            'expires_at.after_or_equal' => 'Tanggal kedaluwarsa tidak boleh sebelum hari ini.',
            'platform_id.required' => 'Pilih platform untuk pengecekan koneksi.',
            'platform_id.exists' => 'Platform tidak ditemukan.',
        ];
    }
}
