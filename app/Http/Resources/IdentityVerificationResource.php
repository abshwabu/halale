<?php

namespace App\Http\Resources;

use App\Models\IdentityVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Redacted status summary — NEVER exposes encrypted national ID numbers,
 * verified DOB, raw provider payloads, or private selfie storage paths.
 *
 * @mixin IdentityVerification
 */
class IdentityVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'status' => $this->status->value,
            'phone_verified' => $this->user?->isPhoneVerified() ?? false,
            'national_id_provider' => $this->national_id_provider,
            'national_id_verified' => $this->hasCompletedNationalId(),
            'age_verified_18_plus' => $this->verified_age_years !== null && $this->verified_age_years >= (int) config('identity.minimum_age', 18),
            'liveness_verified' => $this->hasCompletedLiveness(),
            'marital_status' => $this->marital_status?->value,
            'existing_marriages_count' => $this->existing_marriages_count,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
