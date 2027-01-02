<?php

namespace App\Models;

use App\Enums\IdentityVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'user_id',
    'national_id_provider',
    'national_id_hash',
    'national_id_provider_ref',
    'id_document_type',
    'id_document_front_path',
    'id_document_front_hash',
    'id_document_back_path',
    'id_document_back_hash',
    'national_id_number_encrypted',
    'verified_full_name_encrypted',
    'verified_date_of_birth_encrypted',
    'provider_payload_encrypted',
    'verified_age_years',
    'national_id_verified_at',
    'device_fingerprint',
    'device_verified_at',
    'video_call_recording_path',
    'video_call_recording_hash',
    'video_call_consent_given',
    'video_call_consent_recorded_at',
    'video_call_recorded_at',
    'video_call_moderator_id',
    'video_call_notes',
    'submitted_at',
    'reviewed_by_id',
    'reviewed_at',
    'rejection_reason',
])]
#[Hidden([
    'national_id_hash',
    'national_id_number_encrypted',
    'verified_full_name_encrypted',
    'verified_date_of_birth_encrypted',
    'provider_payload_encrypted',
    'video_call_recording_path',
    'id_document_front_path',
    'id_document_back_path',
])]
class WaliVerification extends Model
{
    protected $attributes = [
        'status' => 'pending',
        'video_call_consent_given' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IdentityVerificationStatus::class,
            'national_id_number_encrypted' => 'encrypted',
            'verified_full_name_encrypted' => 'encrypted',
            'verified_date_of_birth_encrypted' => 'encrypted',
            'provider_payload_encrypted' => 'encrypted:array',
            'verified_age_years' => 'integer',
            'national_id_verified_at' => 'datetime',
            'device_verified_at' => 'datetime',
            'video_call_consent_given' => 'boolean',
            'video_call_consent_recorded_at' => 'datetime',
            'video_call_recorded_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function hasCompletedNationalId(): bool
    {
        return $this->national_id_verified_at !== null
            && $this->national_id_hash !== null
            && $this->verified_age_years !== null
            && $this->verified_age_years >= (int) config('identity.minimum_age', 18);
    }

    public function hasCompletedDevice(): bool
    {
        return $this->device_fingerprint !== null && $this->device_verified_at !== null;
    }

    public function hasCompletedVideoCall(): bool
    {
        return $this->video_call_consent_given
            && $this->video_call_consent_recorded_at !== null
            && $this->video_call_recording_path !== null
            && $this->video_call_recorded_at !== null
            && $this->video_call_moderator_id !== null;
    }

    public function isApproved(): bool
    {
        return $this->status === IdentityVerificationStatus::Approved;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function videoCallModerator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'video_call_moderator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /**
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }
}
