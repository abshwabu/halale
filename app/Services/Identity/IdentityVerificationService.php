<?php

namespace App\Services\Identity;

use App\Contracts\NationalIdProviderInterface;
use App\Enums\IdentityVerificationStatus;
use App\Enums\MaritalStatus;
use App\Exceptions\IdentityVerificationException;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Moderation\ModerationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class IdentityVerificationService
{
    public function __construct(
        private readonly NationalIdProviderInterface $nationalIdProvider,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getOrCreateForUser(User $user): IdentityVerification
    {
        return IdentityVerification::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => IdentityVerificationStatus::Pending],
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function verifyNationalId(
        User $user,
        string $nationalIdNumber,
        array $context = [],
        ?UploadedFile $documentFront = null,
        ?UploadedFile $documentBack = null,
    ): IdentityVerification {
        $verification = $this->getOrCreateForUser($user);
        $this->ensureEditable($verification);

        $disk = (string) config('identity.selfie_disk', 'local');
        $frontPath = null;
        $frontHash = null;
        $backPath = null;
        $backHash = null;

        if ($documentFront !== null) {
            $ext = $documentFront->getClientOriginalExtension() ?: 'jpg';
            $stored = $documentFront->storeAs("id-documents/{$user->id}", 'front-'.Str::uuid()->toString().'.'.$ext, $disk);
            if ($stored !== false) {
                $frontPath = $stored;
                $frontHash = hash('sha256', (string) Storage::disk($disk)->get($stored));
                $context['document_front_hash'] = $frontHash;
            }
        }

        if ($documentBack !== null) {
            $ext = $documentBack->getClientOriginalExtension() ?: 'jpg';
            $stored = $documentBack->storeAs("id-documents/{$user->id}", 'back-'.Str::uuid()->toString().'.'.$ext, $disk);
            if ($stored !== false) {
                $backPath = $stored;
                $backHash = hash('sha256', (string) Storage::disk($disk)->get($stored));
                $context['document_back_hash'] = $backHash;
            }
        }

        $result = $this->nationalIdProvider->verify($nationalIdNumber, $context);

        if (! $result->verified || $result->dateOfBirth === null) {
            $this->auditLogger->record(
                action: 'identity.national_id_failed',
                auditable: $verification,
                actor: $user,
                metadata: [
                    'provider' => $result->provider,
                    'reason' => $result->failureReason,
                ],
            );

            throw new IdentityVerificationException(
                $result->failureReason ?? 'National ID verification failed.',
                'national_id_verification_failed',
                422,
            );
        }

        $minAge = (int) config('identity.minimum_age', 18);
        $age = $result->ageInYears();

        if ($age === null || $age < $minAge) {
            $this->auditLogger->record(
                action: 'identity.underage_rejected',
                auditable: $verification,
                actor: $user,
                metadata: [
                    'provider' => $result->provider,
                    'minimum_age' => $minAge,
                ],
            );

            throw new IdentityVerificationException(
                "Applicants must be at least {$minAge} years old based on verified national ID.",
                'underage_applicant',
                422,
            );
        }

        $hash = IdentityVerification::hashNationalId($result->provider, $nationalIdNumber);

        if (ModerationService::isNationalIdBanned($hash)) {
            $this->auditLogger->record(
                action: 'identity.banned_national_id_blocked',
                auditable: $verification,
                actor: $user,
                metadata: ['provider' => $result->provider],
            );

            throw new IdentityVerificationException(
                'This national ID has been permanently banned from the platform.',
                'national_id_permanently_banned',
                403,
            );
        }

        try {
            return DB::transaction(function () use ($verification, $user, $nationalIdNumber, $result, $age, $hash, $context, $frontPath, $frontHash, $backPath, $backHash): IdentityVerification {
                /** @var IdentityVerification $locked */
                $locked = IdentityVerification::query()
                    ->whereKey($verification->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $duplicateExists = IdentityVerification::query()
                    ->where('national_id_hash', $hash)
                    ->where('user_id', '!=', $user->id)
                    ->exists();

                if ($duplicateExists) {
                    throw new IdentityVerificationException(
                        'This national ID is already registered to another account.',
                        'duplicate_national_id',
                        409,
                    );
                }

                $locked->forceFill([
                    'national_id_provider' => $result->provider,
                    'national_id_hash' => $hash,
                    'national_id_provider_ref' => $result->providerReference,
                    'id_document_type' => $context['document_type'] ?? $locked->id_document_type,
                    'id_document_front_path' => $frontPath ?? $locked->id_document_front_path,
                    'id_document_front_hash' => $frontHash ?? $locked->id_document_front_hash,
                    'id_document_back_path' => $backPath ?? $locked->id_document_back_path,
                    'id_document_back_hash' => $backHash ?? $locked->id_document_back_hash,
                    'national_id_number_encrypted' => trim($nationalIdNumber),
                    'verified_full_name_encrypted' => $result->fullName,
                    'verified_date_of_birth_encrypted' => $result->dateOfBirth->toDateString(),
                    'provider_payload_encrypted' => $result->rawPayload,
                    'verified_age_years' => $age,
                    'national_id_verified_at' => now(),
                ])->save();

                $this->auditLogger->record(
                    action: 'identity.national_id_verified',
                    auditable: $locked,
                    actor: $user,
                    metadata: [
                        'provider' => $result->provider,
                        'provider_ref' => $result->providerReference,
                        'age_verified_18_plus' => true,
                    ],
                );

                return $locked->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new IdentityVerificationException(
                'This national ID is already registered to another account.',
                'duplicate_national_id',
                409,
            );
        }
    }

    public function submitLivenessSelfie(User $user, UploadedFile $selfie, string $challengeToken): IdentityVerification
    {
        $verification = $this->getOrCreateForUser($user);
        $this->ensureEditable($verification);

        $disk = (string) config('identity.selfie_disk', 'local');
        $extension = $selfie->getClientOriginalExtension() ?: 'jpg';
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = $selfie->storeAs("identity-selfies/{$user->id}", $filename, $disk);

        if ($path === false) {
            throw new IdentityVerificationException(
                'Failed to store liveness selfie securely.',
                'liveness_storage_failed',
                500,
            );
        }

        $contents = Storage::disk($disk)->get($path);
        $sha256 = hash('sha256', (string) $contents);

        return DB::transaction(function () use ($verification, $user, $path, $sha256, $challengeToken): IdentityVerification {
            $verification->forceFill([
                'liveness_selfie_path' => $path,
                'liveness_selfie_hash' => $sha256,
                'liveness_challenge_token' => $challengeToken,
                'liveness_passed' => true,
                'liveness_submitted_at' => now(),
            ])->save();

            $this->auditLogger->record(
                action: 'identity.liveness_submitted',
                auditable: $verification,
                actor: $user,
                metadata: [
                    'selfie_sha256' => $sha256,
                ],
            );

            return $verification->refresh();
        });
    }

    /**
     * @param  list<array<string, mixed>>|null  $existingMarriagesDetails
     */
    public function updateMaritalStatus(
        User $user,
        MaritalStatus $maritalStatus,
        int $existingMarriagesCount,
        ?array $existingMarriagesDetails = null,
    ): IdentityVerification {
        $verification = $this->getOrCreateForUser($user);
        $this->ensureEditable($verification);

        if ($maritalStatus === MaritalStatus::Married) {
            if ($existingMarriagesCount < 1 || $existingMarriagesCount > 3) {
                throw new IdentityVerificationException(
                    'Married applicants must declare between 1 and 3 existing marriages.',
                    'invalid_existing_marriages_count',
                    422,
                );
            }

            if (empty($existingMarriagesDetails) || count($existingMarriagesDetails) !== $existingMarriagesCount) {
                throw new IdentityVerificationException(
                    'Details must be provided for every existing marriage.',
                    'missing_existing_marriages_details',
                    422,
                );
            }
        } else {
            if ($existingMarriagesCount !== 0) {
                throw new IdentityVerificationException(
                    'Existing marriages count must be 0 when marital status is not married.',
                    'invalid_existing_marriages_count',
                    422,
                );
            }

            $existingMarriagesDetails = null;
        }

        return DB::transaction(function () use ($verification, $user, $maritalStatus, $existingMarriagesCount, $existingMarriagesDetails): IdentityVerification {
            $verification->forceFill([
                'marital_status' => $maritalStatus,
                'existing_marriages_count' => $existingMarriagesCount,
                'existing_marriages_details_encrypted' => $existingMarriagesDetails,
            ])->save();

            $this->auditLogger->record(
                action: 'identity.marital_status_recorded',
                auditable: $verification,
                actor: $user,
                metadata: [
                    'marital_status' => $maritalStatus->value,
                    'existing_marriages_count' => $existingMarriagesCount,
                ],
            );

            return $verification->refresh();
        });
    }

    public function submitForReview(User $user): IdentityVerification
    {
        $verification = $this->getOrCreateForUser($user);

        if ($verification->status === IdentityVerificationStatus::Approved) {
            throw new IdentityVerificationException(
                'Identity verification is already approved.',
                'already_approved',
                422,
            );
        }

        if ($verification->status === IdentityVerificationStatus::UnderReview) {
            throw new IdentityVerificationException(
                'Identity verification is already awaiting moderator review.',
                'already_under_review',
                422,
            );
        }

        $missing = [];
        if (! $user->isPhoneVerified()) {
            $missing[] = 'phone_otp';
        }
        if (! $verification->hasCompletedNationalId()) {
            $missing[] = 'national_id';
        }
        if (! $verification->hasCompletedLiveness()) {
            $missing[] = 'liveness_selfie';
        }
        if (! $verification->hasCompletedMaritalStatus()) {
            $missing[] = 'marital_status';
        }

        if ($missing !== []) {
            throw new IdentityVerificationException(
                'All verification steps must be completed before moderator review: '.implode(', ', $missing).'.',
                'incomplete_verification',
                422,
            );
        }

        return DB::transaction(function () use ($verification, $user): IdentityVerification {
            $from = $verification->status->value;

            $verification->forceFill([
                'status' => IdentityVerificationStatus::UnderReview,
                'submitted_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $this->auditLogger->record(
                action: 'identity.submitted_for_review',
                auditable: $verification,
                actor: $user,
                fromState: $from,
                toState: IdentityVerificationStatus::UnderReview->value,
            );

            return $verification->refresh();
        });
    }

    public function approve(IdentityVerification $verification, User $moderator, ?string $note = null): IdentityVerification
    {
        if ($verification->user_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot approve their own identity verification.',
                'self_review_forbidden',
                403,
            );
        }

        return DB::transaction(function () use ($verification, $moderator, $note): IdentityVerification {
            /** @var IdentityVerification $locked */
            $locked = IdentityVerification::query()
                ->with('user')
                ->whereKey($verification->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== IdentityVerificationStatus::UnderReview) {
                throw new IdentityVerificationException(
                    'Only verifications in "under_review" status can be approved.',
                    'invalid_verification_status',
                    422,
                );
            }

            if (
                ! $locked->user->isPhoneVerified()
                || ! $locked->hasCompletedNationalId()
                || ! $locked->hasCompletedLiveness()
                || ! $locked->hasCompletedMaritalStatus()
            ) {
                throw new IdentityVerificationException(
                    'Cannot approve an incomplete identity verification.',
                    'incomplete_verification',
                    422,
                );
            }

            $from = $locked->status->value;

            $locked->forceFill([
                'status' => IdentityVerificationStatus::Approved,
                'reviewed_by_id' => $moderator->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $locked->user->forceFill([
                'identity_verified_at' => now(),
            ])->save();

            $this->auditLogger->record(
                action: 'identity.approved',
                auditable: $locked,
                actor: $moderator,
                fromState: $from,
                toState: IdentityVerificationStatus::Approved->value,
                metadata: array_filter(['note' => $note], static fn ($v) => $v !== null),
            );

            return $locked->refresh();
        });
    }

    public function reject(IdentityVerification $verification, User $moderator, string $reason): IdentityVerification
    {
        if ($verification->user_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot reject their own identity verification.',
                'self_review_forbidden',
                403,
            );
        }

        return DB::transaction(function () use ($verification, $moderator, $reason): IdentityVerification {
            /** @var IdentityVerification $locked */
            $locked = IdentityVerification::query()
                ->with('user')
                ->whereKey($verification->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== IdentityVerificationStatus::UnderReview) {
                throw new IdentityVerificationException(
                    'Only verifications in "under_review" status can be rejected.',
                    'invalid_verification_status',
                    422,
                );
            }

            $from = $locked->status->value;

            $locked->forceFill([
                'status' => IdentityVerificationStatus::Rejected,
                'reviewed_by_id' => $moderator->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $locked->user->forceFill([
                'identity_verified_at' => null,
            ])->save();

            $this->auditLogger->record(
                action: 'identity.rejected',
                auditable: $locked,
                actor: $moderator,
                fromState: $from,
                toState: IdentityVerificationStatus::Rejected->value,
                metadata: ['reason' => $reason],
            );

            return $locked->refresh();
        });
    }

    private function ensureEditable(IdentityVerification $verification): void
    {
        if ($verification->status === IdentityVerificationStatus::Approved) {
            throw new IdentityVerificationException(
                'Approved identity verification records cannot be modified.',
                'verification_locked',
                422,
            );
        }

        if ($verification->status === IdentityVerificationStatus::UnderReview) {
            throw new IdentityVerificationException(
                'Identity verification cannot be modified while under moderator review.',
                'verification_under_review',
                422,
            );
        }
    }
}
