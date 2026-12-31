<?php

namespace App\Http\Requests\Wali;

use Illuminate\Foundation\Http\FormRequest;

class RecordWaliVideoCallRequest extends FormRequest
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
            'consent_given' => ['required', 'boolean'],
            'recording' => ['required', 'file', 'mimes:mp4,webm,mov', 'max:51200'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
