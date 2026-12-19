<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreDriverRequest extends FormRequest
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
            'city_id' => ['required', 'uuid'],
            'vehicle_type' => ['nullable', 'string', 'max:40'],
            'max_order_cash' => ['sometimes', 'integer', 'min:0'],
            'is_online' => ['sometimes', 'boolean'],
        ];
    }
}
