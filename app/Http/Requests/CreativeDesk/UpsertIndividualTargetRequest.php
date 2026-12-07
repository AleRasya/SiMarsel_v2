<?php

namespace App\Http\Requests\CreativeDesk;

use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertIndividualTargetRequest extends FormRequest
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
            return Response::deny('Hanya Supervisor divisi Creative atau Marketing yang dapat mengatur target individu.');
        }

        return Response::allow();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('accounts', 'id')],
            'kpi_type' => ['bail', 'required', 'string', Rule::in(CreativeDeskDashboardFilter::KPI_TYPES)],
            'app' => [
                'bail',
                'required',
                'string',
                'max:64',
                Rule::exists('options', 'id')->where('key', CreativeDeskDashboardFilter::OPTION_KEY_APP),
            ],
            'type' => ['bail', 'required', 'string', Rule::in(CreativeDeskDashboardFilter::CONTENT_TYPES)],
            'work_date' => ['bail', 'required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'upload_date' => ['bail', 'required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'amount' => ['bail', 'required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.required' => 'Staff target KPI wajib dipilih.',
            'account_id.integer' => 'ID staff target KPI tidak valid.',
            'account_id.min' => 'ID staff target KPI tidak valid.',
            'account_id.exists' => 'Akun staff target KPI tidak ditemukan.',
            'kpi_type.required' => 'Jenis KPI wajib dipilih.',
            'kpi_type.in' => 'Jenis KPI harus marketing atau creative.',
            'app.required' => 'Apps target wajib dipilih.',
            'app.exists' => 'Apps target tidak ditemukan.',
            'type.required' => 'Tipe konten target wajib dipilih.',
            'type.in' => 'Tipe konten target tidak valid.',
            'work_date.required' => 'Tanggal kerja (work_date) wajib diisi.',
            'work_date.regex' => 'Tanggal kerja harus berformat YYYY-MM-DD yang valid.',
            'work_date.date_format' => 'Tanggal kerja harus berformat YYYY-MM-DD yang valid.',
            'upload_date.required' => 'Tanggal upload (upload_date) wajib diisi.',
            'upload_date.regex' => 'Tanggal upload harus berformat YYYY-MM-DD yang valid.',
            'upload_date.date_format' => 'Tanggal upload harus berformat YYYY-MM-DD yang valid.',
            'amount.required' => 'Jumlah target individu wajib diisi.',
            'amount.integer' => 'Jumlah target individu harus berupa bilangan bulat.',
            'amount.min' => 'Jumlah target individu tidak boleh negatif.',
        ];
    }
}
