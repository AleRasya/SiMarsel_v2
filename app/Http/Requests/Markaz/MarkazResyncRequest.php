<?php

namespace App\Http\Requests\Markaz;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkazResyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-markaz-integration') ?? false;
    }

    public function rules(): array
    {
        return [
            'platform_id' => ['required', 'integer', 'exists:platforms,id'],
            'dataset' => ['required', Rule::in(['transaction', 'downloader', 'both'])],
            'date_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2024-01-01', 'before_or_equal:today'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'platform_id.required' => 'Pilih platform yang akan ditarik ulang.',
            'platform_id.exists' => 'Platform tidak ditemukan.',
            'dataset.required' => 'Pilih jenis data.', 'dataset.in' => 'Jenis data tidak valid.',
            'date_from.required' => 'Isi tanggal mulai.', 'date_to.required' => 'Isi tanggal akhir.',
            '*.date_format' => 'Gunakan tanggal yang valid.',
            'date_from.after_or_equal' => 'Histori SiMarsel dimulai 1 Januari 2024.',
            '*.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
        ];
    }
}
