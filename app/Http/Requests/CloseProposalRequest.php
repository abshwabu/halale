<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CloseProposalRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'state' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'state.prohibited' => 'Clients cannot set proposal state directly.',
        ];
    }
}
