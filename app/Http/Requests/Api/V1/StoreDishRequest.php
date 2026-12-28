<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\AvailabilityMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDishRequest extends FormRequest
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
            'name_ar' => ['required', 'string', 'max:200'],
            'description_ar' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'integer', 'min:0'],
            'prep_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1440'],
            'availability' => ['sometimes', Rule::enum(AvailabilityMode::class)],
            'preorder_lead_hours' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:168'],
            'category_id' => ['nullable', 'uuid'],
            'is_active' => ['sometimes', 'boolean'],
            'photo' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
