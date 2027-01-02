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
            'national_id_number' => ['required', 'string', 'min:4', 'max:64'],
            'provider_otp' => ['nullable', 'string', 'max:32'],
            'document_type' => ['nullable', 'string', 'in:kebele_id,fayda_card,passport,drivers_license'],
            'full_name' => ['nullable', 'string', 'min:2', 'max:160'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'document_front' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'document_back' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'status' => ['prohibited'],
            'verified_age_years' => ['prohibited'],
            'identity_verified_at' => ['prohibited'],
        ];
    }
}
