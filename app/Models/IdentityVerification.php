<?php

namespace App\Models;

use App\Enums\IdentityVerificationStatus;
use App\Enums\MaritalStatus;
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
    'liveness_selfie_path',
    'liveness_selfie_hash',
    'liveness_challenge_token',
    'liveness_passed',
    'liveness_submitted_at',
    'marital_status',
    'existing_marriages_count',
    'existing_marriages_details_encrypted',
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
    'existing_marriages_details_encrypted',
    'liveness_selfie_path',
    'id_document_front_path',
    'id_document_back_path',
])]
class IdentityVerification extends Model
{
    protected $attributes = [
        'status' => 'pending',
        'liveness_passed' => false,
        'existing_marriages_count' => 0,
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
            'liveness_passed' => 'boolean',
            'liveness_submitted_at' => 'datetime',
            'marital_status' => MaritalStatus::class,
            'existing_marriages_count' => 'integer',
            'existing_marriages_details_encrypted' => 'encrypted:array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Deterministic keyed HMAC-SHA256 blind index for enforcing one account per national ID
     * without storing plaintext national IDs in an indexable column.
     */
    public static function hashNationalId(string $provider, string $nationalIdNumber): string
    {
        $normalized = strtoupper((string) preg_replace('/[\s\-]+/', '', trim($nationalIdNumber)));
        $key = (string) config('app.key');

        return hash_hmac('sha256', strtolower($provider).':'.$normalized, $key);
    }

    public function hasCompletedNationalId(): bool
    {
        return $this->national_id_verified_at !== null
            && $this->national_id_hash !== null
            && $this->verified_age_years !== null
            && $this->verified_age_years >= (int) config('identity.minimum_age', 18);
    }

    public function hasCompletedLiveness(): bool
    {
        return $this->liveness_passed && $this->liveness_selfie_path !== null && $this->liveness_submitted_at !== null;
    }

    public function hasCompletedMaritalStatus(): bool
    {
        if ($this->marital_status === null) {
            return false;
        }

        if ($this->marital_status === MaritalStatus::Married) {
            return $this->existing_marriages_count >= 1
                && $this->existing_marriages_count <= 3
                && ! empty($this->existing_marriages_details_encrypted);
        }

        return $this->existing_marriages_count === 0;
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
