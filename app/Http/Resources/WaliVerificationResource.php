<?php

namespace App\Http\Resources;

use App\Models\WaliVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Redacted status summary — never exposes encrypted national ID or raw video recording paths.
 *
 * @mixin WaliVerification
 */
class WaliVerificationResource extends JsonResource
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
            'device_verified' => $this->hasCompletedDevice(),
            'video_call_completed' => $this->hasCompletedVideoCall(),
            'video_call_consent_given' => $this->video_call_consent_given,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
        ];
    }
}
