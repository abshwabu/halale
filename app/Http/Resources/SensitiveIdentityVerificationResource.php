<?php

namespace App\Http\Resources;

use App\Models\IdentityVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Restricted resource ONLY for authorized moderators/admins reviewing an identity verification.
 * Every access to this resource must be authorized via IdentityVerificationPolicy::viewSensitiveData
 * and logged to the append-only audit_logs table.
 *
 * @mixin IdentityVerification
 */
class SensitiveIdentityVerificationResource extends JsonResource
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
            'phone' => $this->user?->phone,
            'phone_verified' => $this->user?->isPhoneVerified() ?? false,
            'national_id_provider' => $this->national_id_provider,
            'national_id_provider_ref' => $this->national_id_provider_ref,
            'national_id_number' => $this->national_id_number_encrypted,
            'verified_full_name' => $this->verified_full_name_encrypted,
            'verified_date_of_birth' => $this->verified_date_of_birth_encrypted,
            'verified_age_years' => $this->verified_age_years,
            'national_id_verified_at' => $this->national_id_verified_at?->toIso8601String(),
            'liveness_passed' => $this->liveness_passed,
            'liveness_selfie_hash' => $this->liveness_selfie_hash,
            'liveness_submitted_at' => $this->liveness_submitted_at?->toIso8601String(),
            'marital_status' => $this->marital_status?->value,
            'existing_marriages_count' => $this->existing_marriages_count,
            'existing_marriages_details' => $this->existing_marriages_details_encrypted,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_by_id' => $this->reviewed_by_id,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
        ];
    }
}
