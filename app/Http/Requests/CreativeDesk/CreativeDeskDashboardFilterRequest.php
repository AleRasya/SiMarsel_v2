<?php

namespace App\Http\Requests\CreativeDesk;

use App\Rules\ExactOptionExists;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared filter contract for CreativeDesk Dashboard endpoints.
 * Supports one period mode at a time: current month (default), month (YYYY-MM), or date_from + date_to.
 */
class CreativeDeskDashboardFilterRequest extends FormRequest
{
    private ?CreativeDeskDashboardFilter $resolvedFilter = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'month' => ['bail', 'nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'date_format:Y-m'],
            'date_from' => ['bail', 'required_with:date_to', 'nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'date_to' => ['bail', 'required_with:date_from', 'nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'apps' => ['nullable', 'array'],
            'apps.*' => [
                'bail',
                'required',
                'string',
                'distinct',
                new ExactOptionExists(CreativeDeskDashboardFilter::OPTION_KEY_APP, 'Apps tidak ditemukan.'),
            ],
            'types' => ['nullable', 'array'],
            'types.*' => ['bail', 'required', 'string', 'distinct', Rule::in(CreativeDeskDashboardFilter::CONTENT_TYPES)],
            'statuses' => ['nullable', 'array'],
            'statuses.*' => [
                'bail',
                'required',
                'string',
                'distinct',
                new ExactOptionExists(CreativeDeskDashboardFilter::OPTION_KEY_STATUS, CreativeDeskDashboardFilter::STATUS_UI_LABEL.' tidak ditemukan.'),
            ],
            'division_ids' => ['nullable', 'array'],
            'division_ids.*' => ['bail', 'required', 'integer', 'distinct', Rule::exists('divisions', 'id')],
            'pic_ids' => ['nullable', 'array'],
            'pic_ids.*' => ['bail', 'required', 'integer', 'distinct', Rule::exists('accounts', 'id')],
        ];
    }

    /**
     * Reject requests that combine month and date range modes.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $hasMonth = $this->filled('month');
                $hasDateRange = $this->filled('date_from') || $this->filled('date_to');

                if ($hasMonth && $hasDateRange) {
                    $validator->errors()->add(
                        'filter',
                        'Pilih salah satu filter periode saja: bulan atau rentang tanggal.',
                    );
                }
            },
        ];
    }

    public function filter(): CreativeDeskDashboardFilter
    {
        if ($this->resolvedFilter !== null) {
            return $this->resolvedFilter;
        }

        $validated = $this->validated();
        $apps = array_values(array_map('strval', $validated['apps'] ?? []));
        $types = array_values(array_map('strval', $validated['types'] ?? []));
        $statuses = array_values(array_map('strval', $validated['statuses'] ?? []));
        $divisionIds = array_values(array_map('intval', $validated['division_ids'] ?? []));
        $picIds = array_values(array_map('intval', $validated['pic_ids'] ?? []));

        if (isset($validated['month'])) {
            return $this->resolvedFilter = CreativeDeskDashboardFilter::month(
                (string) $validated['month'],
                $apps,
                $types,
                $statuses,
                $divisionIds,
                $picIds,
            );
        }

        if (isset($validated['date_from'], $validated['date_to'])) {
            return $this->resolvedFilter = CreativeDeskDashboardFilter::dateRange(
                CarbonImmutable::createFromFormat('!Y-m-d', (string) $validated['date_from'], CreativeDeskDashboardFilter::TIMEZONE),
                CarbonImmutable::createFromFormat('!Y-m-d', (string) $validated['date_to'], CreativeDeskDashboardFilter::TIMEZONE),
                $apps,
                $types,
                $statuses,
                $divisionIds,
                $picIds,
            );
        }

        return $this->resolvedFilter = CreativeDeskDashboardFilter::currentMonth(
            $apps,
            $types,
            $statuses,
            $divisionIds,
            $picIds,
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'required_with' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'integer' => ':attribute harus berupa angka.',
            'array' => ':attribute harus berupa daftar.',
            'distinct' => ':attribute tidak boleh dipilih lebih dari sekali.',
            'exists' => ':attribute tidak ditemukan.',
            'in' => ':attribute tidak valid.',
            'month.regex' => ':attribute harus berformat YYYY-MM.',
            'month.date_format' => ':attribute harus berformat YYYY-MM.',
            'date_from.regex' => ':attribute harus berformat YYYY-MM-DD.',
            'date_from.date_format' => ':attribute harus berformat YYYY-MM-DD.',
            'date_to.regex' => ':attribute harus berformat YYYY-MM-DD.',
            'date_to.date_format' => ':attribute harus berformat YYYY-MM-DD.',
            'date_to.after_or_equal' => ':attribute tidak boleh sebelum tanggal mulai.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'month' => 'Bulan',
            'date_from' => 'Tanggal mulai',
            'date_to' => 'Tanggal akhir',
            'apps' => 'Apps',
            'apps.*' => 'Apps',
            'types' => 'Tipe konten',
            'types.*' => 'Tipe konten',
            'statuses' => CreativeDeskDashboardFilter::STATUS_UI_LABEL,
            'statuses.*' => CreativeDeskDashboardFilter::STATUS_UI_LABEL,
            'division_ids' => 'Divisi',
            'division_ids.*' => 'Divisi',
            'pic_ids' => 'PIC Produksi',
            'pic_ids.*' => 'PIC Produksi',
        ];
    }
}
