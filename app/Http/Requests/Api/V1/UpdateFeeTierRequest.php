<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFeeTierRequest extends FormRequest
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
            'min_km' => ['sometimes', 'numeric', 'min:0', 'max:999.99'],
            'max_km' => ['sometimes', 'numeric', 'max:999.99', Rule::when($this->exists('min_km'), ['gt:min_km'])],
            'fee' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
