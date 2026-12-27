<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\DeliveryMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetKitchenDeliveryRequest extends FormRequest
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
            'delivery_mode' => ['required', Rule::enum(DeliveryMode::class)],
        ];
    }
}
