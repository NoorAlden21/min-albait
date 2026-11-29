<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\AppRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GrantRoleRequest extends FormRequest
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
            'role' => ['required', 'string', Rule::in([
                AppRole::Cook->value,
                AppRole::Driver->value,
                AppRole::Support->value,
                AppRole::Admin->value,
            ])],
        ];
    }
}
