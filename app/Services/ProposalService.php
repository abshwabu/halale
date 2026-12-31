<?php

namespace App\Services;

use App\Domain\Proposal\ProposalStateMachine;
use App\Enums\ProposalState;
use App\Exceptions\ActiveProposalExistsException;
use App\Exceptions\InvalidProposalParticipantException;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ProposalService
{
    public function __construct(
        private readonly ProposalStateMachine $stateMachine,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function create(User $requester, User $recipient, string $intentStatement): Proposal
    {
        if (! $requester->isSeeker()) {
            throw new InvalidProposalParticipantException('Only a seeker can initiate a marriage proposal.');
        }

        if (! $requester->isIdentityVerified()) {
            throw new InvalidProposalParticipantException('You must complete identity verification before sending proposals.');
        }

        if (! $recipient->isSeeker()) {
            throw new InvalidProposalParticipantException('A marriage proposal can only be sent to another seeker.');
        }

        if (! $recipient->isIdentityVerified()) {
            throw new InvalidProposalParticipantException('You can only send marriage proposals to verified seekers.');
        }

        if ($requester->id === $recipient->id) {
            throw new InvalidProposalParticipantException('A seeker cannot send a proposal to themselves.');
        }

        $wali = $recipient->wali;

        if ($wali === null || ! $wali->isWali()) {
            throw new InvalidProposalParticipantException('The recipient seeker must have an assigned wali before receiving proposals.');
        }

        if ($recipient->isFemale() && ! $recipient->hasVerifiedWali()) {
            throw new InvalidProposalParticipantException('Female seekers must have a verified wali (or moderator-approved imam) before receiving proposals.');
        }

        if ($wali->id === $requester->id || $wali->id === $recipient->id) {
            throw new InvalidProposalParticipantException('The assigned wali must be distinct from both seekers.');
        }

        try {
            return DB::transaction(function () use ($requester, $recipient, $wali, $intentStatement): Proposal {
                // Lock both seeker rows in deterministic ID order to prevent race conditions.
                $seekerIds = [$requester->id, $recipient->id];
                sort($seekerIds);
                User::query()->whereIn('id', $seekerIds)->orderBy('id')->lockForUpdate()->get();

                if (Proposal::query()->blockingForSeeker($requester->id)->exists()) {
                    throw new ActiveProposalExistsException(
                        'You already have an active proposal and may not initiate another.'
                    );
                }

                if (Proposal::query()->blockingForSeeker($recipient->id)->exists()) {
                    throw new ActiveProposalExistsException(
                        'The recipient seeker already has an active proposal.'
                    );
                }

                $proposal = Proposal::create([
                    'requester_id' => $requester->id,
                    'recipient_id' => $recipient->id,
                    'wali_id' => $wali->id,
                    'intent_statement' => $intentStatement,
                ]);

                $this->auditLogger->record(
                    action: 'proposal.created',
                    auditable: $proposal,
                    actor: $requester,
                    fromState: null,
                    toState: ProposalState::Requested->value,
                    metadata: [
                        'requester_id' => $requester->id,
                        'recipient_id' => $recipient->id,
                        'wali_id' => $wali->id,
                    ],
                );

                return $proposal->refresh();
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new ActiveProposalExistsException(
                'A seeker may have only one active proposal at a time.'
            );
        }
    }

    public function submitToWali(Proposal $proposal, User $actor, ?string $note = null): Proposal
    {
        return $this->stateMachine->transition(
            proposal: $proposal,
            to: ProposalState::WaliReview,
            actor: $actor,
            metadata: array_filter(['note' => $note], static fn ($v) => $v !== null),
        );
    }

    public function approveWali(Proposal $proposal, User $actor, ?string $note = null): Proposal
    {
        return $this->stateMachine->transition(
            proposal: $proposal,
            to: ProposalState::SupervisedChat,
            actor: $actor,
            metadata: array_filter(['note' => $note], static fn ($v) => $v !== null),
        );
    }

    public function advanceToFamilyMeeting(Proposal $proposal, User $actor, ?string $note = null): Proposal
    {
        return $this->stateMachine->transition(
            proposal: $proposal,
            to: ProposalState::FamilyMeeting,
            actor: $actor,
            metadata: array_filter(['note' => $note], static fn ($v) => $v !== null),
        );
    }

    public function confirmEngagement(Proposal $proposal, User $actor, ?string $note = null): Proposal
    {
        return $this->stateMachine->transition(
            proposal: $proposal,
            to: ProposalState::Engaged,
            actor: $actor,
            metadata: array_filter(['note' => $note], static fn ($v) => $v !== null),
        );
    }

    public function close(Proposal $proposal, User $actor, string $reason): Proposal
    {
        return $this->stateMachine->transition(
            proposal: $proposal,
            to: ProposalState::Closed,
            actor: $actor,
            closeReason: $reason,
        );
    }
}
