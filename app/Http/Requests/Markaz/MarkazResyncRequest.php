<?php

namespace App\Http\Requests\Markaz;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->has('date_from') && ! $validator->errors()->has('date_to')) {
                $from = CarbonImmutable::parse($this->input('date_from'));
                $to = CarbonImmutable::parse($this->input('date_to'));
                if ($from->diffInDays($to) >= 7) {
                    $validator->errors()->add('date_to', 'Manual resync maksimal 7 hari kalender, termasuk tanggal mulai dan akhir. Backfill besar melalui command developer pada 01.00–04.00 WIB.');
                }
            }
        }];
    }
}
