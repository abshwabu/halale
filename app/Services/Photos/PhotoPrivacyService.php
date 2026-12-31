<?php

namespace App\Services\Photos;

use App\Enums\ProposalState;
use App\Exceptions\IdentityVerificationException;
use App\Models\Proposal;
use App\Models\ProposalPhotoRelease;
use App\Models\SeekerPhoto;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class PhotoPrivacyService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function uploadPhoto(User $seeker, UploadedFile $file, bool $isPrimary = false): SeekerPhoto
    {
        if (! $seeker->isSeeker()) {
            throw new IdentityVerificationException('Only seekers may upload profile photos.', 'seeker_required', 403);
        }

        $maxPhotos = (int) config('photos.max_photos_per_seeker', 5);
        if (SeekerPhoto::query()->where('user_id', $seeker->id)->count() >= $maxPhotos) {
            throw new IdentityVerificationException("You may upload at most {$maxPhotos} photos.", 'max_photos_reached', 422);
        }

        $disk = (string) config('photos.disk', 'local');
        if ($disk === 'public') {
            throw new IdentityVerificationException('Photos must never be stored on a public disk.', 'insecure_photo_disk', 500);
        }

        $extension = $file->getClientOriginalExtension() ?: 'jpg';
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = $file->storeAs("private-photos/{$seeker->id}", $filename, $disk);

        if ($path === false) {
            throw new IdentityVerificationException('Failed to store photo in private storage.', 'photo_storage_failed', 500);
        }

        $contents = (string) Storage::disk($disk)->get($path);
        $sha256 = hash('sha256', $contents);

        return DB::transaction(function () use ($seeker, $disk, $path, $file, $sha256, $isPrimary): SeekerPhoto {
            if ($isPrimary) {
                SeekerPhoto::query()->where('user_id', $seeker->id)->update(['is_primary' => false]);
            }

            $photo = SeekerPhoto::create([
                'user_id' => $seeker->id,
                'storage_disk' => $disk,
                'original_path' => $path,
                'mime_type' => (string) ($file->getMimeType() ?: 'image/jpeg'),
                'sha256_hash' => $sha256,
                'is_primary' => $isPrimary,
            ]);

            $this->auditLogger->record(
                action: 'photo.uploaded',
                auditable: $photo,
                actor: $seeker,
                metadata: ['sha256_hash' => $sha256],
            );

            return $photo->refresh();
        });
    }

    public function deletePhoto(User $owner, SeekerPhoto $photo): void
    {
        if ($photo->user_id !== $owner->id) {
            throw new IdentityVerificationException('You may only delete your own photos.', 'forbidden_photo_delete', 403);
        }

        DB::transaction(function () use ($owner, $photo): void {
            Storage::disk($photo->storage_disk)->delete($photo->original_path);

            $this->auditLogger->record(
                action: 'photo.deleted',
                auditable: $photo,
                actor: $owner,
            );

            $photo->delete();
        });
    }

    /**
     * Seeker approves releasing their own photos for a specific active proposal.
     */
    public function approveBySeeker(Proposal $proposal, User $owner): ProposalPhotoRelease
    {
        if ($proposal->state === ProposalState::Closed) {
            throw new IdentityVerificationException(
                'Cannot release photos for a closed proposal.',
                'proposal_closed',
                422,
            );
        }

        if (! $proposal->involvesSeeker($owner)) {
            throw new IdentityVerificationException(
                'Only a participating seeker may approve photo release for this proposal.',
                'not_proposal_participant',
                403,
            );
        }

        $viewerId = $proposal->requester_id === $owner->id
            ? $proposal->recipient_id
            : $proposal->requester_id;

        return DB::transaction(function () use ($proposal, $owner, $viewerId): ProposalPhotoRelease {
            $release = ProposalPhotoRelease::query()->firstOrCreate(
                [
                    'proposal_id' => $proposal->id,
                    'owner_id' => $owner->id,
                ],
                [
                    'viewer_id' => $viewerId,
                ],
            );

            $release->forceFill([
                'viewer_id' => $viewerId,
                'seeker_approved_at' => now(),
                'revoked_at' => null,
            ])->save();

            $this->auditLogger->record(
                action: 'photo.release_approved_by_seeker',
                auditable: $release,
                actor: $owner,
                metadata: [
                    'proposal_id' => $proposal->id,
                    'owner_id' => $owner->id,
                    'viewer_id' => $viewerId,
                ],
            );

            return $release->refresh();
        });
    }

    /**
     * Assigned wali approves releasing the female seeker's photos for a specific active proposal.
     */
    public function approveByWali(Proposal $proposal, User $wali): ProposalPhotoRelease
    {
        if ($proposal->state === ProposalState::Closed) {
            throw new IdentityVerificationException(
                'Cannot release photos for a closed proposal.',
                'proposal_closed',
                422,
            );
        }

        if (! $proposal->isAssignedWali($wali)) {
            throw new IdentityVerificationException(
                'Only the assigned wali for this proposal may approve photo release.',
                'not_assigned_wali',
                403,
            );
        }

        $proposal->loadMissing(['requester', 'recipient']);

        // Determine which seeker is the female ward under this wali.
        $owner = $proposal->recipient->isFemale()
            ? $proposal->recipient
            : ($proposal->requester->isFemale() ? $proposal->requester : $proposal->recipient);

        $viewerId = $proposal->requester_id === $owner->id
            ? $proposal->recipient_id
            : $proposal->requester_id;

        return DB::transaction(function () use ($proposal, $wali, $owner, $viewerId): ProposalPhotoRelease {
            $release = ProposalPhotoRelease::query()->firstOrCreate(
                [
                    'proposal_id' => $proposal->id,
                    'owner_id' => $owner->id,
                ],
                [
                    'viewer_id' => $viewerId,
                ],
            );

            $release->forceFill([
                'viewer_id' => $viewerId,
                'wali_approved_at' => now(),
                'wali_approved_by_id' => $wali->id,
                'revoked_at' => null,
            ])->save();

            $this->auditLogger->record(
                action: 'photo.release_approved_by_wali',
                auditable: $release,
                actor: $wali,
                metadata: [
                    'proposal_id' => $proposal->id,
                    'owner_id' => $owner->id,
                    'viewer_id' => $viewerId,
                ],
            );

            return $release->refresh();
        });
    }

    /**
     * Immediately revokes all photo releases tied to a proposal when it closes.
     */
    public function revokeForProposal(Proposal $proposal): void
    {
        ProposalPhotoRelease::query()
            ->where('proposal_id', $proposal->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Evaluates whether $viewer currently has active, approved access to $owner's photos
     * within the scope of $proposal.
     */
    public function canViewPhotos(Proposal $proposal, User $owner, User $viewer): bool
    {
        if ($proposal->state === ProposalState::Closed) {
            return false;
        }

        if (! $proposal->involvesSeeker($owner) || ! $proposal->involvesSeeker($viewer) || $owner->id === $viewer->id) {
            return false;
        }

        $release = ProposalPhotoRelease::query()
            ->where('proposal_id', $proposal->id)
            ->where('owner_id', $owner->id)
            ->where('viewer_id', $viewer->id)
            ->first();

        if ($release === null) {
            return false;
        }

        return $release->isEffectivelyActive($proposal, $owner);
    }

    /**
     * Generates a short-lived, viewer-bound signed URL for streaming a watermarked photo.
     */
    public function generateSignedPhotoUrl(Proposal $proposal, SeekerPhoto $photo, User $viewer): string
    {
        $ttl = (int) config('photos.signed_url_ttl_seconds', 120);

        return URL::temporarySignedRoute(
            'api.photos.stream',
            now()->addSeconds($ttl),
            [
                'proposal' => $proposal->id,
                'photo' => $photo->id,
                'viewer' => $viewer->id,
            ],
        );
    }
}
