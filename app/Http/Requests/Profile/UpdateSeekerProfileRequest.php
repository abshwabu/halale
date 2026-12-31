<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSeekerProfileRequest extends FormRequest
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
            'city' => ['nullable', 'string', 'max:128'],
            'country' => ['nullable', 'string', 'max:128'],
            'education' => ['nullable', 'string', 'max:128'],
            'occupation' => ['nullable', 'string', 'max:128'],
            'religiosity_summary' => ['nullable', 'string', 'max:1000'],
            'marriage_timeline' => ['nullable', 'string', 'max:64'],
            'bio' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
