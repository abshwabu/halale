<?php

namespace App\Http\Resources;

use App\Models\ImamWaliRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImamWaliRequest
 */
class ImamWaliRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ward_id' => $this->ward_id,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'assigned_imam_id' => $this->assigned_imam_id,
            'reviewed_by_id' => $this->reviewed_by_id,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'decision_notes' => $this->decision_notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
