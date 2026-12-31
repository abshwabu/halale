<?php

namespace App\Http\Resources;

use App\Models\Proposal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Proposal
 */
class ProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requester_id' => $this->requester_id,
            'recipient_id' => $this->recipient_id,
            'wali_id' => $this->wali_id,
            'state' => $this->state->value,
            'intent_statement' => $this->intent_statement,
            'close_reason' => $this->close_reason,
            'closed_by_id' => $this->closed_by_id,
            'wali_reviewed_at' => $this->wali_reviewed_at?->toIso8601String(),
            'supervised_chat_started_at' => $this->supervised_chat_started_at?->toIso8601String(),
            'family_meeting_scheduled_at' => $this->family_meeting_scheduled_at?->toIso8601String(),
            'engaged_at' => $this->engaged_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
