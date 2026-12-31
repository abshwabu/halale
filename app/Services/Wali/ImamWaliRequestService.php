<?php

namespace App\Services\Wali;

use App\Enums\ImamRequestStatus;
use App\Enums\WaliLinkStatus;
use App\Enums\WaliRelationship;
use App\Exceptions\IdentityVerificationException;
use App\Models\ImamWaliRequest;
use App\Models\User;
use App\Models\WaliLink;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class ImamWaliRequestService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function submitRequest(User $ward, string $reason): ImamWaliRequest
    {
        if (! $ward->isSeeker() || ! $ward->isFemale()) {
            throw new IdentityVerificationException(
                'Only female seekers without an eligible wali may request an approved imam.',
                'female_seeker_required',
                422,
            );
        }

        if ($ward->hasVerifiedWali()) {
            throw new IdentityVerificationException(
                'You already have a verified wali linked to your account.',
                'already_has_verified_wali',
                409,
            );
        }

        $pendingExists = ImamWaliRequest::query()
            ->where('ward_id', $ward->id)
            ->where('status', ImamRequestStatus::PendingReview->value)
            ->exists();

        if ($pendingExists) {
            throw new IdentityVerificationException(
                'You already have a pending imam wali request under moderator review.',
                'imam_request_already_pending',
                409,
            );
        }

        return DB::transaction(function () use ($ward, $reason): ImamWaliRequest {
            $request = ImamWaliRequest::create([
                'ward_id' => $ward->id,
                'reason' => $reason,
                'status' => ImamRequestStatus::PendingReview,
            ]);

            $this->auditLogger->record(
                action: 'wali.imam_request_created',
                auditable: $request,
                actor: $ward,
                metadata: ['ward_id' => $ward->id],
            );

            return $request->refresh();
        });
    }

    public function approve(
        ImamWaliRequest $imamRequest,
        User $moderator,
        User $imam,
        ?string $decisionNotes = null,
    ): ImamWaliRequest {
        if ($imamRequest->ward_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot approve their own imam request.',
                'self_review_forbidden',
                403,
            );
        }

        if (! $imam->isApprovedImam() || ! ($imam->waliVerification?->isApproved() ?? false)) {
            throw new IdentityVerificationException(
                'The assigned guardian must be a vetted, approved imam with an approved wali verification.',
                'invalid_approved_imam',
                422,
            );
        }

        return DB::transaction(function () use ($imamRequest, $moderator, $imam, $decisionNotes): ImamWaliRequest {
            /** @var ImamWaliRequest $locked */
            $locked = ImamWaliRequest::query()
                ->with('ward')
                ->whereKey($imamRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ImamRequestStatus::PendingReview) {
                throw new IdentityVerificationException(
                    'Only pending imam requests can be approved.',
                    'invalid_imam_request_status',
                    422,
                );
            }

            $from = $locked->status->value;

            // Revoke any prior non-approved links for this ward so the approved imam link is active.
            WaliLink::query()
                ->where('ward_id', $locked->ward_id)
                ->whereIn('status', [WaliLinkStatus::Pending->value, WaliLinkStatus::UnderReview->value])
                ->update(['status' => WaliLinkStatus::Revoked->value]);

            $link = WaliLink::create([
                'ward_id' => $locked->ward_id,
                'wali_id' => $imam->id,
                'relationship' => WaliRelationship::ApprovedImam,
                'status' => WaliLinkStatus::Approved,
                'reviewed_by_id' => $moderator->id,
                'reviewed_at' => now(),
            ]);

            $locked->ward->forceFill(['wali_id' => $imam->id])->save();

            $locked->forceFill([
                'status' => ImamRequestStatus::Approved,
                'assigned_imam_id' => $imam->id,
                'reviewed_by_id' => $moderator->id,
                'reviewed_at' => now(),
                'decision_notes' => $decisionNotes,
            ])->save();

            $this->auditLogger->record(
                action: 'wali.imam_request_approved',
                auditable: $locked,
                actor: $moderator,
                fromState: $from,
                toState: ImamRequestStatus::Approved->value,
                metadata: [
                    'ward_id' => $locked->ward_id,
                    'assigned_imam_id' => $imam->id,
                    'wali_link_id' => $link->id,
                ],
            );

            return $locked->refresh();
        });
    }

    public function reject(ImamWaliRequest $imamRequest, User $moderator, string $reason): ImamWaliRequest
    {
        if ($imamRequest->ward_id === $moderator->id) {
            throw new IdentityVerificationException(
                'A moderator cannot reject their own imam request.',
                'self_review_forbidden',
                403,
            );
        }

        return DB::transaction(function () use ($imamRequest, $moderator, $reason): ImamWaliRequest {
            /** @var ImamWaliRequest $locked */
            $locked = ImamWaliRequest::query()
                ->whereKey($imamRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ImamRequestStatus::PendingReview) {
                throw new IdentityVerificationException(
                    'Only pending imam requests can be rejected.',
                    'invalid_imam_request_status',
                    422,
                );
            }

            $from = $locked->status->value;

            $locked->forceFill([
                'status' => ImamRequestStatus::Rejected,
                'reviewed_by_id' => $moderator->id,
                'reviewed_at' => now(),
                'decision_notes' => $reason,
            ])->save();

            $this->auditLogger->record(
                action: 'wali.imam_request_rejected',
                auditable: $locked,
                actor: $moderator,
                fromState: $from,
                toState: ImamRequestStatus::Rejected->value,
                metadata: ['reason' => $reason],
            );

            return $locked->refresh();
        });
    }
}
