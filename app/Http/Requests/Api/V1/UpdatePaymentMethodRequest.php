<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name_ar' => ['sometimes', 'string', 'min:1', 'max:200'],
            'recipient_name' => ['sometimes', 'string', 'min:1', 'max:200'],
            'account_code' => ['sometimes', 'string', 'min:1', 'max:100'],
            'instructions_ar' => ['sometimes', 'string', 'min:1', 'max:500'],
            'logo_url' => ['sometimes', 'nullable', 'url', 'max:2000'],
            'qr_url' => ['sometimes', 'nullable', 'url', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
