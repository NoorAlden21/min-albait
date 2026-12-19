<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDriverRequest extends FormRequest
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
            'city_id' => ['sometimes', 'uuid'],
            'vehicle_type' => ['sometimes', 'nullable', 'string', 'max:40'],
            'max_order_cash' => ['sometimes', 'integer', 'min:0'],
            'is_online' => ['sometimes', 'boolean'],
        ];
    }
}
