<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('code')) {
            $this->merge(['code' => strtolower(trim((string) $this->input('code')))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'min:1', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'name_ar' => ['required', 'string', 'min:1', 'max:200'],
            'recipient_name' => ['required', 'string', 'min:1', 'max:200'],
            'account_code' => ['required', 'string', 'min:1', 'max:100'],
            'instructions_ar' => ['required', 'string', 'min:1', 'max:500'],
            'logo_url' => ['nullable', 'url', 'max:2000'],
            'qr_url' => ['nullable', 'url', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
