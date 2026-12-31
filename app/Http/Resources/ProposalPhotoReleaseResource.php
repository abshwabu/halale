<?php

namespace App\Http\Resources;

use App\Models\ProposalPhotoRelease;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProposalPhotoRelease
 */
class ProposalPhotoReleaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isReleased = $this->relationLoaded('proposal') && $this->relationLoaded('owner')
            ? $this->isEffectivelyActive($this->proposal, $this->owner)
            : false;

        return [
            'id' => $this->id,
            'proposal_id' => $this->proposal_id,
            'owner_id' => $this->owner_id,
            'viewer_id' => $this->viewer_id,
            'seeker_approved' => $this->seeker_approved_at !== null,
            'wali_approved' => $this->wali_approved_at !== null,
            'is_released' => $isReleased,
            'revoked_at' => $this->revoked_at?->toIso8601String(),
        ];
    }
}
