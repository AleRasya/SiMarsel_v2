<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Account;
use App\Models\Content;
use App\Services\ContentWorkflowService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateContentMarketingPicRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', Content::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'marketing_user_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                if ($validator->errors()->has('marketing_user_id')) {
                    return;
                }

                $account = Account::query()->with('division')->find((int) $this->input('marketing_user_id'));

                if (! $workflowService->isEligibleMarketingPicAccount($account)) {
                    $validator->errors()->add('marketing_user_id', 'PIC Marketing harus akun aktif dari divisi Marketing.');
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
            'marketing_user_id.required' => 'PIC Marketing wajib dipilih.',
            'marketing_user_id.integer' => 'ID PIC Marketing tidak valid.',
            'marketing_user_id.min' => 'ID PIC Marketing tidak valid.',
        ];
    }
}
