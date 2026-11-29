<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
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
            'phone' => ['required', 'string'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'locale' => ['sometimes', 'nullable', 'string', 'max:16'],
            'device' => ['sometimes', 'array'],
            'device.fcm_token' => ['required_with:device', 'string', 'max:4096'],
            'device.platform' => ['nullable', 'string', 'max:32'],
        ];
    }
}
