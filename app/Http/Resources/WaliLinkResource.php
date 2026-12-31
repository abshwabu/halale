<?php

namespace App\Http\Resources;

use App\Models\WaliLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WaliLink
 */
class WaliLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ward_id' => $this->ward_id,
            'wali_id' => $this->wali_id,
            'relationship' => $this->relationship->value,
            'family_group_code' => $this->family_group_code,
            'status' => $this->status->value,
            'flagged_unrelated_wards' => $this->flagged_unrelated_wards,
            'flag_reason' => $this->flag_reason,
            'flagged_at' => $this->flagged_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
