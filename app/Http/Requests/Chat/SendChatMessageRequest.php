<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class SendChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Text-only messages: media, attachments, and disappearing-message fields are strictly prohibited.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxLength = (int) config('chat.max_message_length', 2000);

        return [
            'body' => ['required', 'string', 'min:1', "max:{$maxLength}"],
            'media' => ['prohibited'],
            'attachments' => ['prohibited'],
            'file' => ['prohibited'],
            'image' => ['prohibited'],
            'audio' => ['prohibited'],
            'video' => ['prohibited'],
            'expires_in' => ['prohibited'],
            'disappearing' => ['prohibited'],
            'ttl' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'media.prohibited' => 'Supervised chat is text-only; media is not permitted.',
            'attachments.prohibited' => 'Supervised chat is text-only; attachments are not permitted.',
            'file.prohibited' => 'Supervised chat is text-only; files are not permitted.',
            'image.prohibited' => 'Supervised chat is text-only; images are not permitted.',
            'expires_in.prohibited' => 'Disappearing messages are not permitted in supervised chat.',
            'disappearing.prohibited' => 'Disappearing messages are not permitted in supervised chat.',
            'ttl.prohibited' => 'Disappearing messages are not permitted in supervised chat.',
        ];
    }
}
