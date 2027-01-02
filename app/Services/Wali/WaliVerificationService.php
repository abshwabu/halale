<?php

namespace App\Services\Wali;

use App\Contracts\NationalIdProviderInterface;
use App\Enums\IdentityVerificationStatus;
use App\Enums\WaliLinkStatus;
use App\Enums\WaliRelationship;
use App\Exceptions\IdentityVerificationException;
use App\Models\ComplianceFlag;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\WaliLink;
use App\Models\WaliVerification;
use App\Services\AuditLogger;
use App\Services\Moderation\ModerationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WaliVerificationService
{
    public function __construct(
        private readonly NationalIdProviderInterface $nationalIdProvider,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getOrCreateForWali(User $wali): WaliVerification
    {
        if (! $wali->isWali()) {
            throw new IdentityVerificationException(
                'Only users with the wali role can complete wali verification.',
                'invalid_wali_role',
                403,
            );
        }

        return WaliVerification::query()->firstOrCreate(
            ['user_id' => $wali->id],
            ['status' => IdentityVerificationStatus::Pending],
        );
    }

    public function linkWali(
        User $ward,
        User $wali,
        WaliRelationship $relationship,
        ?string $familyGroupCode = null,
        ?string $wardDeviceFingerprint = null,
    ): WaliLink {
        if (! $ward->isSeeker() || ! $ward->isFemale()) {
            throw new IdentityVerificationException(
                'Only female seekers may link a wali.',
                'female_seeker_required',
                422,
            );
        }

        if (! $wali->isWali() || $wali->id === $ward->id) {
            throw new IdentityVerificationException(
                'The selected guardian must be a distinct user with the wali role.',
                'invalid_wali_user',
                422,
            );
        }

        if ($relationship === WaliRelationship::ApprovedImam) {
            throw new IdentityVerificationException(
                'Assigning an approved imam requires a moderator-reviewed imam request.',
                'imam_requires_moderator_review',
                422,
            );
        }

        $normalizedFamilyCode = $familyGroupCode !== null && trim($familyGroupCode) !== ''
            ? strtoupper(trim($familyGroupCode))
            : null;

        if ($wardDeviceFingerprint !== null && trim($wardDeviceFingerprint) !== '') {
            $ward->forceFill(['device_fingerprint' => trim($wardDeviceFingerprint)])->save();
        }

        // Enforce different phone and device if both are already populated.
        $this->assertDistinctPhone($wali, $ward);
        $this->assertDistinctDevice($wali, $ward, $wali->waliVerification?->device_fingerprint ?? $wali->device_fingerprint);

        $existingActiveForWard = WaliLink::query()
            ->where('ward_id', $ward->id)
            ->whereIn('status', [
                WaliLinkStatus::Pending->value,
                WaliLinkStatus::UnderReview->value,
                WaliLinkStatus::Approved->value,
            ])
            ->exists();

        if ($existingActiveForWard) {
            throw new IdentityVerificationException(
                'You already have an active or pending wali link.',
                'active_wali_link_exists',
                409,
            );
        }

        return DB::transaction(function () use ($ward, $wali, $relationship, $normalizedFamilyCode): WaliLink {
            $link = WaliLink::create([
                'ward_id' => $ward->id,
                'wali_id' => $wali->id,
                'relationship' => $relationship,
                'family_group_code' => $normalizedFamilyCode,
                'status' => WaliLinkStatus::Pending,
            ]);

            $this->auditLogger->record(
                action: 'wali.link_requested',
                auditable: $link,
                actor: $ward,
                metadata: [
                    'ward_id' => $ward->id,
                    'wali_id' => $wali->id,
                    'relationship' => $relationship->value,
                ],
            );

            $this->detectAndFlagUnrelatedWards($wali, $link);

            return $link->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function verifyNationalId(
        User $wali,
        string $nationalIdNumber,
        array $context = [],
        ?UploadedFile $documentFront = null,
        ?UploadedFile $documentBack = null,
    ): WaliVerification {
        $verification = $this->getOrCreateForWali($wali);
        $this->ensureEditable($verification);

        $disk = (string) config('identity.selfie_disk', 'local');
        $frontPath = null;
        $frontHash = null;
        $backPath = null;
        $backHash = null;

        if ($documentFront !== null) {
            $ext = $documentFront->getClientOriginalExtension() ?: 'jpg';
            $stored = $documentFront->storeAs("id-documents/wali-{$wali->id}", 'front-'.Str::uuid()->toString().'.'.$ext, $disk);
            if ($stored !== false) {
                $frontPath = $stored;
                $frontHash = hash('sha256', (string) Storage::disk($disk)->get($stored));
                $context['document_front_hash'] = $frontHash;
            }
        }

        if ($documentBack !== null) {
            $ext = $documentBack->getClientOriginalExtension() ?: 'jpg';
            $stored = $documentBack->storeAs("id-documents/wali-{$wali->id}", 'back-'.Str::uuid()->toString().'.'.$ext, $disk);
            if ($stored !== false) {
                $backPath = $stored;
                $backHash = hash('sha256', (string) Storage::disk($disk)->get($stored));
                $context['document_back_hash'] = $backHash;
            }
        }

        $result = $this->nationalIdProvider->verify($nationalIdNumber, $context);

        if (! $result->verified || $result->dateOfBirth === null) {
            $this->auditLogger->record(
                action: 'wali.national_id_failed',
                auditable: $verification,
                actor: $wali,
                metadata: [
                    'provider' => $result->provider,
                    'reason' => $result->failureReason,
                ],
            );

            throw new IdentityVerificationException(
                $result->failureReason ?? 'Wali national ID verification failed.',
                'national_id_verification_failed',
                422,
            );
        }

        $minAge = (int) config('identity.minimum_age', 18);
        $age = $result->ageInYears();

        if ($age === null || $age < $minAge) {
            throw new IdentityVerificationException(
                "A wali must be at least {$minAge} years old based on verified national ID.",
                'underage_wali',
                422,
            );
        }

        $hash = IdentityVerification::hashNationalId($result->provider, $nationalIdNumber);

        if (ModerationService::isNationalIdBanned($hash)) {
            throw new IdentityVerificationException(
                'This national ID has been permanently banned from the platform.',
                'national_id_permanently_banned',
                403,
            );
        }

        // Ensure the wali is not reusing any linked ward's national ID.
        $wardIds = $this->activeWardIdsFor($wali);
        if ($wardIds !== []) {
            $collidesWithWardId = IdentityVerification::query()
                ->whereIn('user_id', $wardIds)
                ->where('national_id_hash', $hash)
                ->exists();

            if ($collidesWithWardId) {
                throw new IdentityVerificationException(
                    'A wali must verify with their own national ID, distinct from the seeker.',
                    'wali_same_national_id_as_ward',
                    422,
                );
            }
        }

        try {
            return DB::transaction(function () use ($verification, $wali, $nationalIdNumber, $result, $age, $hash, $context, $frontPath, $frontHash, $backPath, $backHash): WaliVerification {
                $duplicateWali = WaliVerification::query()
                    ->where('national_id_hash', $hash)
                    ->where('user_id', '!=', $wali->id)
                    ->exists();

                if ($duplicateWali) {
                    throw new IdentityVerificationException(
                        'This national ID is already registered to another wali account.',
                        'duplicate_national_id',
                        409,
                    );
                }

                $verification->forceFill([
                    'national_id_provider' => $result->provider,
                    'national_id_hash' => $hash,
                    'national_id_provider_ref' => $result->providerReference,
                    'id_document_type' => $context['document_type'] ?? $verification->id_document_type,
                    'id_document_front_path' => $frontPath ?? $verification->id_document_front_path,
                    'id_document_front_hash' => $frontHash ?? $verification->id_document_front_hash,
                    'id_document_back_path' => $backPath ?? $verification->id_document_back_path,
                    'id_document_back_hash' => $backHash ?? $verification->id_document_back_hash,
                    'national_id_number_encrypted' => trim($nationalIdNumber),
                    'verified_full_name_encrypted' => $result->fullName,
                    'verified_date_of_birth_encrypted' => $result->dateOfBirth->toDateString(),
                    'provider_payload_encrypted' => $result->rawPayload,
                    'verified_age_years' => $age,
                    'national_id_verified_at' => now(),
                ])->save();

                $this->auditLogger->record(
                    action: 'wali.national_id_verified',
                    auditable: $verification,
                    actor: $wali,
                    metadata: [
                        'provider' => $result->provider,
                        'provider_ref' => $result->providerReference,
                    ],
                );

                return $verification->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new IdentityVerificationException(
                'This national ID is already registered to another wali account.',
                'duplicate_national_id',
                409,
            );
        }
    }

    public function registerDevice(User $wali, string $deviceFingerprint): WaliVerification
    {
        $verification = $this->getOrCreateForWali($wali);
        $this->ensureEditable($verification);

        $normalizedDevice = trim($deviceFingerprint);

        if (ModerationService::isDeviceBanned($normalizedDevice)) {
            throw new IdentityVerificationException(
                'This device has been permanently banned from the platform.',
                'device_permanently_banned',
                403,
            );
        }

        // Enforce device separation against every linked ward.
        foreach ($this->activeWardsFor($wali) as $ward) {
            $this->assertDistinctDevice($wali, $ward, $normalizedDevice);
        }

        return DB::transaction(function () use ($verification, $wali, $normalizedDevice): WaliVerification {
            $wali->forceFill(['device_fingerprint' => $normalizedDevice])->save();

            $verification->forceFill([
                'device_fingerprint' => $normalizedDevice,
                'device_verified_at' => now(),
            ])->save();

            $this->auditLogger->record(
                action: 'wali.device_registered',
                auditable: $verification,
                actor: $wali,
            );

            return $verification->refresh();
        });
    }

    public function submitForReview(User $wali): WaliVerification
    {
        $verification = $this->getOrCreateForWali($wali);
        $this->ensureEditable($verification);

        $missing = [];
        if (! $wali->isPhoneVerified()) {
            $missing[] = 'phone_otp';
        }
        if (! $verification->hasCompletedNationalId()) {
            $missing[] = 'national_id';
        }
        if (! $verification->hasCompletedDevice()) {
            $missing[] = 'device_verification';
        }

        $activeWards = $this->activeWardsFor($wali);
        if ($activeWards === [] && ! $wali->isApprovedImam()) {
            $missing[] = 'declared_relationship';
        }

        if ($missing !== []) {
            throw new IdentityVerificationException(
                'Wali verification is incomplete: '.implode(', ', $missing).'.',
                'incomplete_wali_verification',
                422,
            );
        }

        // Enforce distinct phone & distinct device against every active ward.
        foreach ($activeWards as $ward) {
            $this->assertDistinctPhone($wali, $ward);
            $this->assertDistinctDevice($wali, $ward, $verification->device_fingerprint);
        }

        return DB::transaction(function () use ($verification, $wali): WaliVerification {
            $from = $verification->status->value;

            $verification->forceFill([
                'status' => IdentityVerificationStatus::UnderReview,
                'submitted_at' => now(),
                'rejection_reason' => null,
            ])->save();

            WaliLink::query()
                ->where('wali_id', $wali->id)
                ->where('status', WaliLinkStatus::Pending->value)
                ->update(['status' => WaliLinkStatus::UnderReview->value]);

            $this->auditLogger->record(
                action: 'wali.submitted_for_review',
                auditable: $verification,
                actor: $wali,
                fromState: $from,
                toState: IdentityVerificationStatus::UnderReview->value,
            );

            return $verification->refresh();
        });
    }

    public function recordModeratorVideoCall(
        WaliVerification $verification,
        User $moderator,
        bool $consentGiven,
        UploadedFile $recording,
        ?string $notes = null,
    ): WaliVerification {
        if ($verification->user_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot conduct a verification video call for themselves.',
                'self_review_forbidden',
                403,
            );
        }

        if (! $consentGiven) {
            throw new IdentityVerificationException(
                'Explicit recording consent from the wali is required before recording the video call.',
                'video_call_consent_required',
                422,
            );
        }

        $disk = (string) config('identity.selfie_disk', 'local');
        $extension = $recording->getClientOriginalExtension() ?: 'mp4';
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = $recording->storeAs("wali-video-calls/{$verification->user_id}", $filename, $disk);

        if ($path === false) {
            throw new IdentityVerificationException(
                'Failed to store video call recording securely.',
                'video_call_storage_failed',
                500,
            );
        }

        $sha256 = hash('sha256', (string) Storage::disk($disk)->get($path));

        return DB::transaction(function () use ($verification, $moderator, $path, $sha256, $notes): WaliVerification {
            $now = now();

            $verification->forceFill([
                'video_call_recording_path' => $path,
                'video_call_recording_hash' => $sha256,
                'video_call_consent_given' => true,
                'video_call_consent_recorded_at' => $now,
                'video_call_recorded_at' => $now,
                'video_call_moderator_id' => $moderator->id,
                'video_call_notes' => $notes,
            ])->save();

            $this->auditLogger->record(
                action: 'wali.video_call_recorded',
                auditable: $verification,
                actor: $moderator,
                metadata: [
                    'recording_sha256' => $sha256,
                    'consent_given' => true,
                ],
            );

            return $verification->refresh();
        });
    }

    public function approve(WaliVerification $verification, User $moderator, ?string $note = null): WaliVerification
    {
        if ($verification->user_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot approve their own wali verification.',
                'self_review_forbidden',
                403,
            );
        }

        return DB::transaction(function () use ($verification, $moderator, $note): WaliVerification {
            /** @var WaliVerification $locked */
            $locked = WaliVerification::query()
                ->with('user')
                ->whereKey($verification->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== IdentityVerificationStatus::UnderReview) {
                throw new IdentityVerificationException(
                    'Only wali verifications in "under_review" status can be approved.',
                    'invalid_verification_status',
                    422,
                );
            }

            $wali = $locked->user;

            if (! $wali->isPhoneVerified() || ! $locked->hasCompletedNationalId() || ! $locked->hasCompletedDevice()) {
                throw new IdentityVerificationException(
                    'Cannot approve wali verification without verified phone, national ID, and device.',
                    'incomplete_wali_verification',
                    422,
                );
            }

            if (! $locked->hasCompletedVideoCall()) {
                throw new IdentityVerificationException(
                    'A recorded moderator video call with explicit consent is required before approving a wali.',
                    'video_call_required',
                    422,
                );
            }

            foreach ($this->activeWardsFor($wali) as $ward) {
                $this->assertDistinctPhone($wali, $ward);
                $this->assertDistinctDevice($wali, $ward, $locked->device_fingerprint);
            }

            $from = $locked->status->value;

            $locked->forceFill([
                'status' => IdentityVerificationStatus::Approved,
                'reviewed_by_id' => $moderator->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            // Approve pending/under_review links for this wali and attach wali_id on each ward.
            $links = WaliLink::query()
                ->with('ward')
                ->where('wali_id', $wali->id)
                ->whereIn('status', [WaliLinkStatus::Pending->value, WaliLinkStatus::UnderReview->value])
                ->get();

            foreach ($links as $link) {
                $link->forceFill([
                    'status' => WaliLinkStatus::Approved,
                    'reviewed_by_id' => $moderator->id,
                    'reviewed_at' => now(),
                ])->save();

                $link->ward->forceFill(['wali_id' => $wali->id])->save();
            }

            $this->auditLogger->record(
                action: 'wali.approved',
                auditable: $locked,
                actor: $moderator,
                fromState: $from,
                toState: IdentityVerificationStatus::Approved->value,
                metadata: array_filter(['note' => $note], static fn ($v) => $v !== null),
            );

            return $locked->refresh();
        });
    }

    public function reject(WaliVerification $verification, User $moderator, string $reason): WaliVerification
    {
        if ($verification->user_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot reject their own wali verification.',
                'self_review_forbidden',
                403,
            );
        }

        return DB::transaction(function () use ($verification, $moderator, $reason): WaliVerification {
            /** @var WaliVerification $locked */
            $locked = WaliVerification::query()
                ->whereKey($verification->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== IdentityVerificationStatus::UnderReview) {
                throw new IdentityVerificationException(
                    'Only wali verifications in "under_review" status can be rejected.',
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

            WaliLink::query()
                ->where('wali_id', $locked->user_id)
                ->whereIn('status', [WaliLinkStatus::Pending->value, WaliLinkStatus::UnderReview->value])
                ->update([
                    'status' => WaliLinkStatus::Rejected->value,
                    'reviewed_by_id' => $moderator->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => $reason,
                ]);

            $this->auditLogger->record(
                action: 'wali.rejected',
                auditable: $locked,
                actor: $moderator,
                fromState: $from,
                toState: IdentityVerificationStatus::Rejected->value,
                metadata: ['reason' => $reason],
            );

            return $locked->refresh();
        });
    }

    /**
     * Flags a non-imam wali when linked to multiple women who do not share a declared family group.
     */
    private function detectAndFlagUnrelatedWards(User $wali, WaliLink $newLink): void
    {
        if ($wali->isApprovedImam() || $newLink->relationship === WaliRelationship::ApprovedImam) {
            return;
        }

        $otherLinks = WaliLink::query()
            ->where('wali_id', $wali->id)
            ->where('id', '!=', $newLink->id)
            ->whereIn('status', [
                WaliLinkStatus::Pending->value,
                WaliLinkStatus::UnderReview->value,
                WaliLinkStatus::Approved->value,
            ])
            ->get();

        if ($otherLinks->isEmpty()) {
            return;
        }

        $unrelatedLinks = $otherLinks->filter(function (WaliLink $existing) use ($newLink): bool {
            if ($newLink->family_group_code === null || $existing->family_group_code === null) {
                return true;
            }

            return strtoupper($newLink->family_group_code) !== strtoupper($existing->family_group_code);
        });

        if ($unrelatedLinks->isEmpty()) {
            return;
        }

        $reason = 'One non-imam wali is linked to multiple unrelated women.';
        $now = now();

        $newLink->forceFill([
            'flagged_unrelated_wards' => true,
            'flag_reason' => $reason,
            'flagged_at' => $now,
        ])->save();

        foreach ($unrelatedLinks as $existing) {
            $existing->forceFill([
                'flagged_unrelated_wards' => true,
                'flag_reason' => $reason,
                'flagged_at' => $now,
            ])->save();
        }

        $involvedWardIds = $unrelatedLinks->pluck('ward_id')->push($newLink->ward_id)->unique()->values()->all();
        $involvedLinkIds = $unrelatedLinks->pluck('id')->push($newLink->id)->unique()->values()->all();

        $flag = ComplianceFlag::create([
            'flag_type' => 'wali_linked_to_unrelated_women',
            'severity' => 'high',
            'subject_user_id' => $wali->id,
            'status' => 'open',
            'description' => $reason,
            'metadata' => [
                'wali_id' => $wali->id,
                'ward_ids' => $involvedWardIds,
                'wali_link_ids' => $involvedLinkIds,
            ],
        ]);

        $this->auditLogger->record(
            action: 'wali.flagged_unrelated_women',
            auditable: $flag,
            actor: null,
            metadata: [
                'wali_id' => $wali->id,
                'ward_ids' => $involvedWardIds,
                'wali_link_ids' => $involvedLinkIds,
            ],
        );
    }

    private function assertDistinctPhone(User $wali, User $ward): void
    {
        if ($wali->phone !== null && $ward->phone !== null && $wali->phone === $ward->phone) {
            throw new IdentityVerificationException(
                'A wali must verify using a different phone number than the seeker.',
                'wali_same_phone_as_ward',
                422,
            );
        }
    }

    private function assertDistinctDevice(User $wali, User $ward, ?string $waliDevice): void
    {
        if ($waliDevice !== null && $ward->device_fingerprint !== null && $waliDevice === $ward->device_fingerprint) {
            throw new IdentityVerificationException(
                'A wali must verify using a different device than the seeker.',
                'wali_same_device_as_ward',
                422,
            );
        }
    }

    /**
     * @return list<int>
     */
    private function activeWardIdsFor(User $wali): array
    {
        return WaliLink::query()
            ->where('wali_id', $wali->id)
            ->whereIn('status', [
                WaliLinkStatus::Pending->value,
                WaliLinkStatus::UnderReview->value,
                WaliLinkStatus::Approved->value,
            ])
            ->pluck('ward_id')
            ->all();
    }

    /**
     * @return list<User>
     */
    private function activeWardsFor(User $wali): array
    {
        $ids = $this->activeWardIdsFor($wali);

        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->get()->all();
    }

    private function ensureEditable(WaliVerification $verification): void
    {
        if ($verification->status === IdentityVerificationStatus::Approved) {
            throw new IdentityVerificationException(
                'Approved wali verification records cannot be modified.',
                'verification_locked',
                422,
            );
        }

        if ($verification->status === IdentityVerificationStatus::UnderReview) {
            throw new IdentityVerificationException(
                'Wali verification cannot be modified while under moderator review.',
                'verification_under_review',
                422,
            );
        }
    }
}
