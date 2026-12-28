<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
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
            'client_request_id' => ['required', 'uuid'],
            'kitchen_id' => ['required', 'uuid'],
            'address_id' => ['sometimes', 'nullable', 'uuid'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'scheduled_for' => ['sometimes', 'nullable', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.dish_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.notes' => ['nullable', 'string', 'max:200'],
        ];
    }
}
