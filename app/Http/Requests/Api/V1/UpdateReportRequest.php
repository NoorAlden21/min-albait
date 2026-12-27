<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\DisputeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                DisputeStatus::Investigating->value,
                DisputeStatus::Resolved->value,
                DisputeStatus::Rejected->value,
            ])],
            'resolution' => ['nullable', 'string', 'max:2000'],
            'refund_amount' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
