<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateProposalRequest extends FormRequest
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
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'intent_statement' => ['required', 'string', 'min:10', 'max:2000'],
            'state' => ['prohibited'],
            'wali_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'state.prohibited' => 'Clients cannot set proposal state directly.',
            'wali_id.prohibited' => 'Wali is determined server-side from the recipient profile.',
        ];
    }
}
