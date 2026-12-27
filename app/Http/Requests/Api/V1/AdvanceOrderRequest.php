<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdvanceOrderRequest extends FormRequest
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
                OrderStatus::Preparing->value,
                OrderStatus::ReadyForPickup->value,
                OrderStatus::PickedUp->value,
                OrderStatus::Delivered->value,
            ])],
        ];
    }
}
