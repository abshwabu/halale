<?php

namespace App\Http\Requests\Wali;

use Illuminate\Foundation\Http\FormRequest;

class ApproveImamWaliRequest extends FormRequest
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
            'imam_id' => ['required', 'integer', 'exists:users,id'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
