<?php

namespace App\Services\Moderation;

use App\Domain\Proposal\ProposalStateMachine;
use App\Enums\ProposalState;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Exceptions\IdentityVerificationException;
use App\Models\PermanentBan;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserReport;
use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ModerationService
{
    public function __construct(
        private readonly ProposalStateMachine $proposalStateMachine,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function fileReport(
        User $reporter,
        User $reportedUser,
        ReportCategory $category,
        string $description,
        ?Proposal $proposal = null,
    ): UserReport {
        if ($reporter->id === $reportedUser->id) {
            throw new IdentityVerificationException('You cannot report your own account.', 'cannot_report_self', 422);
        }

        return DB::transaction(function () use ($reporter, $reportedUser, $category, $description, $proposal): UserReport {
            $report = UserReport::create([
                'reporter_id' => $reporter->id,
                'reported_user_id' => $reportedUser->id,
                'proposal_id' => $proposal?->id,
                'category' => $category,
                'description' => $description,
                'status' => ReportStatus::Open,
            ]);

            $this->auditLogger->record(
                action: 'moderation.report_filed',
                auditable: $report,
                actor: $reporter,
                metadata: [
                    'reported_user_id' => $reportedUser->id,
                    'category' => $category->value,
                ],
            );

            return $report->refresh();
        });
    }

    public function resolveReport(
        UserReport $report,
        User $staff,
        ReportStatus $status,
        string $resolutionNotes,
    ): UserReport {
        if (! $staff->isModerator() && ! $staff->isAdmin()) {
            throw new IdentityVerificationException('Only staff may resolve user reports.', 'staff_only', 403);
        }

        return DB::transaction(function () use ($report, $staff, $status, $resolutionNotes): UserReport {
            $from = $report->status->value;

            $report->forceFill([
                'status' => $status,
                'assigned_moderator_id' => $staff->id,
                'resolution_notes' => $resolutionNotes,
                'resolved_at' => in_array($status, [ReportStatus::Resolved, ReportStatus::Dismissed], true) ? now() : null,
            ])->save();

            $this->auditLogger->record(
                action: 'moderation.report_updated',
                auditable: $report,
                actor: $staff,
                fromState: $from,
                toState: $status->value,
                metadata: ['resolution_notes' => $resolutionNotes],
            );

            return $report->refresh();
        });
    }

    public function suspendUser(User $target, User $staff, CarbonInterface $until, string $reason): User
    {
        $this->assertCanSanction($staff, $target);

        return DB::transaction(function () use ($target, $staff, $until, $reason): User {
            $target->forceFill([
                'suspended_until' => $until,
                'suspension_reason' => $reason,
            ])->save();

            // Revoke all active API tokens.
            $target->tokens()->delete();

            $this->auditLogger->record(
                action: 'moderation.user_suspended',
                auditable: $target,
                actor: $staff,
                metadata: [
                    'suspended_until' => $until->toIso8601String(),
                    'reason' => $reason,
                ],
            );

            return $target->refresh();
        });
    }

    public function liftSuspension(User $target, User $staff, string $reason): User
    {
        $this->assertCanSanction($staff, $target);

        return DB::transaction(function () use ($target, $staff, $reason): User {
            $target->forceFill([
                'suspended_until' => null,
                'suspension_reason' => null,
            ])->save();

            $this->auditLogger->record(
                action: 'moderation.suspension_lifted',
                auditable: $target,
                actor: $staff,
                metadata: ['reason' => $reason],
            );

            return $target->refresh();
        });
    }

    /**
     * Permanently bans a user account AND records their national ID blind-index hash
     * and device fingerprint so they cannot re-register under a new account.
     */
    public function permanentlyBan(User $target, User $staff, string $reason): PermanentBan
    {
        $this->assertCanSanction($staff, $target);

        return DB::transaction(function () use ($target, $staff, $reason): PermanentBan {
            $target->loadMissing(['identityVerification', 'waliVerification']);

            $nationalIdHash = $target->identityVerification?->national_id_hash
                ?? $target->waliVerification?->national_id_hash;

            $deviceFingerprint = $target->device_fingerprint
                ?? $target->waliVerification?->device_fingerprint;

            $target->forceFill([
                'banned_at' => now(),
                'ban_reason' => $reason,
            ])->save();

            // Revoke all active API tokens.
            $target->tokens()->delete();

            // Close any active proposals involving the banned user (which also revokes photo access & chats).
            $activeProposals = Proposal::query()
                ->whereNotIn('state', [ProposalState::Engaged->value, ProposalState::Closed->value])
                ->where(function ($q) use ($target): void {
                    $q->where('requester_id', $target->id)
                        ->orWhere('recipient_id', $target->id)
                        ->orWhere('wali_id', $target->id);
                })
                ->get();

            foreach ($activeProposals as $proposal) {
                $this->proposalStateMachine->transition(
                    proposal: $proposal,
                    to: ProposalState::Closed,
                    actor: $staff,
                    closeReason: 'Closed due to permanent account ban.',
                );
            }

            $ban = PermanentBan::create([
                'user_id' => $target->id,
                'national_id_hash' => $nationalIdHash,
                'device_fingerprint' => $deviceFingerprint,
                'reason' => $reason,
                'banned_by_id' => $staff->id,
                'banned_at' => now(),
            ]);

            $this->auditLogger->record(
                action: 'moderation.user_permanently_banned',
                auditable: $ban,
                actor: $staff,
                metadata: [
                    'target_user_id' => $target->id,
                    'banned_by_national_id' => $nationalIdHash !== null,
                    'banned_by_device' => $deviceFingerprint !== null,
                    'reason' => $reason,
                ],
            );

            return $ban->refresh();
        });
    }

    public static function isNationalIdBanned(string $nationalIdHash): bool
    {
        return PermanentBan::query()
            ->where('national_id_hash', $nationalIdHash)
            ->exists();
    }

    public static function isDeviceBanned(?string $deviceFingerprint): bool
    {
        if ($deviceFingerprint === null || trim($deviceFingerprint) === '') {
            return false;
        }

        return PermanentBan::query()
            ->where('device_fingerprint', trim($deviceFingerprint))
            ->exists();
    }

    private function assertCanSanction(User $staff, User $target): void
    {
        if (! $staff->isModerator() && ! $staff->isAdmin()) {
            throw new IdentityVerificationException('Only moderators and admins may sanction users.', 'staff_only', 403);
        }

        if ($staff->id === $target->id) {
            throw new IdentityVerificationException('Staff cannot suspend or ban their own account.', 'self_sanction_forbidden', 403);
        }

        if ($target->isAdmin() && ! $staff->isAdmin()) {
            throw new IdentityVerificationException('Moderators cannot sanction administrator accounts.', 'insufficient_role', 403);
        }
    }
}
