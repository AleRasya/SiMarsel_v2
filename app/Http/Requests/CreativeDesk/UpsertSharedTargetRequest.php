<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Division;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpsertSharedTargetRequest extends FormRequest
{
    public function authorize(): Response
    {
        $actor = $this->user();

        if ($actor === null) {
            return Response::deny('Silakan login terlebih dahulu.');
        }

        $actor->loadMissing(['role', 'division']);

        $isEligibleDivision = $actor->division !== null
            && (CreativeDeskDashboardFilter::isMarketingDivision($actor->division->code_division, $actor->division->name)
                || CreativeDeskDashboardFilter::isCreativeDivision($actor->division->code_division, $actor->division->name));

        if (! $actor->isSupervisor() || ! $isEligibleDivision) {
            return Response::deny('Hanya Supervisor divisi Creative atau Marketing yang dapat mengatur target bersama.');
        }

        return Response::allow();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'app' => [
                'bail',
                'required',
                'string',
                'max:64',
                Rule::exists('options', 'id')->where('key', CreativeDeskDashboardFilter::OPTION_KEY_APP),
            ],
            'type' => ['bail', 'required', 'string', Rule::in(CreativeDeskDashboardFilter::CONTENT_TYPES)],
            'date' => ['bail', 'required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'amount' => ['bail', 'required', 'integer', 'min:0'],
            'divisions' => ['present', 'array'],
            'divisions.*.division_id' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
            'divisions.*.amount' => ['bail', 'required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $divisions = $this->input('divisions');

                if (! is_array($divisions)) {
                    return;
                }

                foreach ($divisions as $index => $item) {
                    $field = "divisions.{$index}.division_id";

                    if ($validator->errors()->has($field) || ! is_array($item) || ! array_key_exists('division_id', $item)) {
                        continue;
                    }

                    $division = Division::query()->find((int) $item['division_id']);

                    if ($division === null) {
                        $validator->errors()->add($field, 'Divisi pembagian target tidak ditemukan.');

                        continue;
                    }

                    $isEligible = CreativeDeskDashboardFilter::isMarketingDivision($division->code_division, $division->name)
                        || CreativeDeskDashboardFilter::isCreativeDivision($division->code_division, $division->name);

                    if (! $isEligible) {
                        $validator->errors()->add($field, 'Divisi pembagian target harus berasal dari divisi Marketing atau Creative.');
                    }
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
            'app.required' => 'Apps target wajib dipilih.',
            'app.exists' => 'Apps target tidak ditemukan.',
            'type.required' => 'Tipe konten target wajib dipilih.',
            'type.in' => 'Tipe konten target tidak valid.',
            'date.required' => 'Tanggal target wajib diisi.',
            'date.regex' => 'Tanggal target harus berformat YYYY-MM-DD yang valid.',
            'date.date_format' => 'Tanggal target harus berformat YYYY-MM-DD yang valid.',
            'amount.required' => 'Jumlah target bersama wajib diisi.',
            'amount.integer' => 'Jumlah target bersama harus berupa bilangan bulat.',
            'amount.min' => 'Jumlah target bersama tidak boleh negatif.',
            'divisions.present' => 'Field divisions wajib disertakan.',
            'divisions.array' => 'Field divisions harus berupa daftar.',
            'divisions.*.division_id.required' => 'Divisi pembagian target wajib diisi.',
            'divisions.*.division_id.integer' => 'ID divisi pembagian target tidak valid.',
            'divisions.*.division_id.min' => 'ID divisi pembagian target tidak valid.',
            'divisions.*.division_id.distinct' => 'Divisi pembagian target tidak boleh dipilih lebih dari sekali.',
            'divisions.*.amount.required' => 'Jumlah target divisi wajib diisi.',
            'divisions.*.amount.integer' => 'Jumlah target divisi harus berupa bilangan bulat.',
            'divisions.*.amount.min' => 'Jumlah target divisi tidak boleh negatif.',
        ];
    }
}
