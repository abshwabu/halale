<?php

namespace App\Http\Requests\Identity;

use App\Enums\MaritalStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMaritalStatusRequest extends FormRequest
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
            'marital_status' => ['required', 'string', Rule::in(MaritalStatus::values())],
            'existing_marriages_count' => ['required', 'integer', 'min:0', 'max:3'],
            'existing_marriages_details' => ['nullable', 'array', 'required_if:marital_status,married'],
            'existing_marriages_details.*.married_since_year' => ['required_with:existing_marriages_details', 'integer', 'min:1950', 'max:'.date('Y')],
            'existing_marriages_details.*.spouse_aware' => ['required_with:existing_marriages_details', 'boolean'],
            'existing_marriages_details.*.dependents_count' => ['required_with:existing_marriages_details', 'integer', 'min:0', 'max:20'],
            'status' => ['prohibited'],
        ];
    }
}
