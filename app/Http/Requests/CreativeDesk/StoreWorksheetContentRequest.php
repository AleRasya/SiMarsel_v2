<?php

namespace App\Http\Requests\CreativeDesk;

use App\Http\Requests\CreativeDesk\Concerns\ValidatesWorksheetSheet;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWorksheetContentRequest extends FormRequest
{
    use ValidatesWorksheetSheet;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = is_string($this->input('type')) ? $this->input('type') : null;

        $rules = [
            'title' => ['required', 'string', 'max:5000'],
            'app' => ['required', 'string', 'max:64'],
            'type' => ['required', 'string', Rule::in(CreativeDeskDashboardFilter::CONTENT_TYPES)],
            'type_no' => [
                'nullable',
                'integer',
                'min:1',
                Rule::unique('contents', 'type_no')->where(fn ($query) => $query->where('type', $type)),
            ],
            'created_date' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'production_start_date' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'script_status' => ['required', 'string', 'max:64'],
            'creative_status' => ['required', 'string', 'max:64'],
            'qc_status' => ['required', 'string', 'max:64'],
            'talent_status' => ['nullable', 'string', 'max:64'],
            'priority' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:10000'],
            ...$this->sheetRulesForType($type),
        ];

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->rejectDedicatedEndpointFields($validator, [
                    'pic_account_id',
                    'pic_division_id',
                    'published_date',
                    'talent_name',
                    'link',
                    'link_at',
                    'upload_date',
                ]);

                $type = is_string($this->input('type')) ? $this->input('type') : null;

                $this->validateActiveOption($validator, 'app', 'app', 'Apps');
                $this->validateActiveOption($validator, 'script_status', 'script', 'Status Skrip');
                $this->validateActiveOption($validator, 'creative_status', 'creative', 'Status Produksi');
                $this->validateActiveOption($validator, 'qc_status', 'qc', 'Status QC');

                if ($this->filled('priority')) {
                    $this->validateActiveOption($validator, 'priority', 'priority', 'Prioritas');
                }

                if ($type !== null && $type !== 'Video' && $this->input('talent_status') !== null) {
                    $validator->errors()->add(
                        'talent_status',
                        'Status Take hanya berlaku untuk konten bertipe Video.',
                    );
                } elseif ($type === 'Video' && $this->input('talent_status') !== null) {
                    $this->validateActiveOption($validator, 'talent_status', 'talent', 'Status Take');
                }

                $this->validateSheetKeysForType($validator, $type);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul konten wajib diisi.',
            'app.required' => 'Apps wajib dipilih.',
            'type.required' => 'Tipe konten wajib dipilih.',
            'type.in' => 'Tipe konten harus Video, Carousel, atau Singlepost.',
            'type_no.integer' => 'Nomor konten harus berupa angka.',
            'type_no.min' => 'Nomor konten minimal 1.',
            'type_no.unique' => 'Nomor konten sudah digunakan pada tipe yang sama.',
            'created_date.regex' => 'Tanggal buat harus berformat YYYY-MM-DD.',
            'created_date.date_format' => 'Tanggal buat harus berformat YYYY-MM-DD.',
            'production_start_date.regex' => 'Tanggal rencana mulai produksi harus berformat YYYY-MM-DD.',
            'production_start_date.date_format' => 'Tanggal rencana mulai produksi harus berformat YYYY-MM-DD.',
            'script_status.required' => 'Status Skrip wajib diisi.',
            'creative_status.required' => 'Status Produksi wajib diisi.',
            'qc_status.required' => 'Status QC wajib diisi.',
            'sheet.array' => 'Struktur sheet harus berupa objek JSON yang valid.',
        ];
    }
}
