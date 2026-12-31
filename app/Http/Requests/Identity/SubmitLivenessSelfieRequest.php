<?php

namespace App\Http\Requests\Identity;

use Illuminate\Foundation\Http\FormRequest;

class SubmitLivenessSelfieRequest extends FormRequest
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
            'selfie' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'challenge_token' => ['required', 'string', 'min:8', 'max:128'],
            'status' => ['prohibited'],
            'liveness_passed' => ['prohibited'],
        ];
    }
}
