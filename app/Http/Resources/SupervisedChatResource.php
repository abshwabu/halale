<?php

namespace App\Http\Resources;

use App\Models\SupervisedChat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupervisedChat
 */
class SupervisedChatResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'proposal_id' => $this->proposal_id,
            'requester_id' => $this->requester_id,
            'recipient_id' => $this->recipient_id,
            'wali_id' => $this->wali_id,
            'wali_joined' => $this->hasWaliJoined(),
            'wali_joined_at' => $this->wali_joined_at?->toIso8601String(),
            'is_expired' => $this->isExpired(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
        ];
    }
}
