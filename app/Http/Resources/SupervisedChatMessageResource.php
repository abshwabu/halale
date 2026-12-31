<?php

namespace App\Http\Resources;

use App\Models\SupervisedChatMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupervisedChatMessage
 */
class SupervisedChatMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'chat_id' => $this->chat_id,
            'sender_id' => $this->sender_id,
            'body' => $this->body,
            'status' => $this->status->value,
            'hold_reasons' => $this->hold_reasons,
            'moderated_by_id' => $this->moderated_by_id,
            'moderated_at' => $this->moderated_at?->toIso8601String(),
            'moderation_notes' => $this->moderation_notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
