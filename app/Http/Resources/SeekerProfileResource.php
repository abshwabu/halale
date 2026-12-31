<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Safe matchmaking profile — never leaks phone, email, national ID data, or photo URLs.
 * Photos remain hidden by default until explicitly released for a specific active proposal.
 *
 * @mixin User
 */
class SeekerProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'gender' => $this->gender?->value,
            'has_wali' => $this->wali_id !== null,
            'identity_verified' => $this->isIdentityVerified(),
            'marital_status' => $this->identityVerification?->marital_status?->value,
            'existing_marriages_count' => $this->identityVerification?->existing_marriages_count ?? 0,
            'profile' => [
                'city' => $this->profile?->city,
                'country' => $this->profile?->country,
                'education' => $this->profile?->education,
                'occupation' => $this->profile?->occupation,
                'religiosity_summary' => $this->profile?->religiosity_summary,
                'marriage_timeline' => $this->profile?->marriage_timeline,
                'bio' => $this->profile?->bio,
            ],
            'photos_hidden' => true,
            'photo_count' => $this->photos_count ?? $this->photos()->count(),
        ];
    }
}
