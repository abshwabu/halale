<?php

namespace App\Http\Resources;

use App\Models\ComplianceFlag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ComplianceFlag
 */
class ComplianceFlagResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'flag_type' => $this->flag_type,
            'severity' => $this->severity,
            'subject_user_id' => $this->subject_user_id,
            'status' => $this->status,
            'description' => $this->description,
            'metadata' => $this->metadata,
            'resolved_by_id' => $this->resolved_by_id,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
