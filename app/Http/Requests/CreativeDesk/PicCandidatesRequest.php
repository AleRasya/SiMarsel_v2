<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Division;
use App\Services\ContentWorkflowService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PicCandidatesRequest extends FormRequest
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
            'division_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                if ($validator->errors()->has('division_id') || $this->input('division_id') === null) {
                    return;
                }

                $division = Division::query()->find((int) $this->input('division_id'));

                if ($division === null) {
                    $validator->errors()->add('division_id', 'Divisi PIC tidak ditemukan.');

                    return;
                }

                if (! $workflowService->isEligiblePicDivision($division)) {
                    $validator->errors()->add('division_id', 'Divisi PIC harus berasal dari divisi Marketing atau Creative.');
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
            'division_id.integer' => 'ID divisi PIC tidak valid.',
            'division_id.min' => 'ID divisi PIC tidak valid.',
        ];
    }
}
