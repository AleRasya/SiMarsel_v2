<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Option;
use App\Support\CreativeDeskDashboardFilter;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nama Talent for Tambah and Edit Data Talent. The route checks ContentPolicy::manage before this runs.
 */
class TalentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // TrimStrings and ConvertEmptyStringsToNull run first, so a name of only spaces fails `required`.
            'label' => ['bail', 'required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                // Case-insensitive on every driver; archived talents are excluded so a removed name can be added again.
                // shortcut: check runs outside the create/rename transaction, two simultaneous identical submits can both pass; add a DB unique index if that shows up.
                $taken = Option::query()->forKey(CreativeDeskDashboardFilter::OPTION_KEY_TALENT)->active()
                    ->whereRaw('LOWER(label) = ?', [mb_strtolower($value)])
                    ->when($this->route('talent'), fn ($query, $id) => $query->whereKeyNot($id))
                    ->exists();

                if ($taken) {
                    $fail('Nama Talent sudah ada.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.required' => 'Nama Talent wajib diisi.',
            'label.string' => 'Nama Talent harus berupa teks.',
            'label.max' => 'Nama Talent maksimal 255 karakter.',
        ];
    }
}
