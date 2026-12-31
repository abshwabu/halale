<?php

namespace App\Http\Requests\Identity;

use Illuminate\Foundation\Http\FormRequest;

class VerifyNationalIdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'national_id_number' => ['required', 'string', 'min:6', 'max:64'],
            'provider_otp' => ['nullable', 'string', 'max:32'],
            'status' => ['prohibited'],
            'verified_age_years' => ['prohibited'],
            'identity_verified_at' => ['prohibited'],
        ];
    }
}
