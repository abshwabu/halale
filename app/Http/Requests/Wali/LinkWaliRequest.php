<?php

namespace App\Http\Requests\Wali;

use App\Enums\WaliRelationship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkWaliRequest extends FormRequest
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
            'wali_id' => ['required', 'integer', 'exists:users,id'],
            'relationship' => ['required', 'string', Rule::in(WaliRelationship::values())],
            'family_group_code' => ['nullable', 'string', 'min:3', 'max:64'],
            'device_fingerprint' => ['nullable', 'string', 'min:8', 'max:128'],
            'status' => ['prohibited'],
        ];
    }
}
