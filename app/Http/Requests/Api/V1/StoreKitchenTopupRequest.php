<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreKitchenTopupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('method')) {
            $this->merge(['method' => strtolower(trim((string) $this->input('method')))]);
        }

        if ($this->exists('reference')) {
            $this->merge(['reference' => trim((string) $this->input('reference'))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', 'min:1', 'max:40'],
            'reference' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
