<?php

namespace App\Domain\Proposal;

use App\Enums\ProposalState;
use App\Exceptions\InvalidProposalTransitionException;
use App\Models\Proposal;
use App\Models\ProposalPhotoRelease;
use App\Models\SupervisedChat;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class ProposalStateMachine
{
    /**
     * Authoritative transition map for the Sharia-compliant marriage proposal lifecycle:
     * requested -> wali_review -> supervised_chat -> family_meeting -> engaged | closed
     * Any non-terminal state may also transition to closed.
     *
     * @var array<string, list<ProposalState>>
     */
    private const array TRANSITIONS = [
        ProposalState::Requested->value => [
            ProposalState::WaliReview,
            ProposalState::Closed,
        ],
        ProposalState::WaliReview->value => [
            ProposalState::SupervisedChat,
            ProposalState::Closed,
        ],
        ProposalState::SupervisedChat->value => [
            ProposalState::FamilyMeeting,
            ProposalState::Closed,
        ],
        ProposalState::FamilyMeeting->value => [
            ProposalState::Engaged,
            ProposalState::Closed,
        ],
        ProposalState::Engaged->value => [],
        ProposalState::Closed->value => [],
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return list<ProposalState>
     */
    public function allowedTargets(ProposalState $from): array
    {
        return self::TRANSITIONS[$from->value];
    }

    public function canTransition(ProposalState $from, ProposalState $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from->value], true);
    }

    /**
     * Returns every forbidden (from, to) state transition pair across the 6x6 state matrix.
     *
     * @return list<array{0: ProposalState, 1: ProposalState}>
     */
    public static function allForbiddenTransitions(): array
    {
        $forbidden = [];

        foreach (ProposalState::cases() as $from) {
            foreach (ProposalState::cases() as $to) {
                if (! in_array($to, self::TRANSITIONS[$from->value], true)) {
                    $forbidden[] = [$from, $to];
                }
            }
        }

        return $forbidden;
    }

    /**
     * Atomically validate and apply a state transition, recording an append-only audit entry.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function transition(
        Proposal $proposal,
        ProposalState $to,
        User $actor,
        array $metadata = [],
        ?string $closeReason = null,
    ): Proposal {
        return DB::transaction(function () use ($proposal, $to, $actor, $metadata, $closeReason): Proposal {
            /** @var Proposal $locked */
            $locked = Proposal::query()
                ->whereKey($proposal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $from = $locked->state;

            if (! $this->canTransition($from, $to)) {
                throw new InvalidProposalTransitionException($from, $to);
            }

            $attributes = match ($to) {
                ProposalState::WaliReview => ['wali_reviewed_at' => now()],
                ProposalState::SupervisedChat => ['supervised_chat_started_at' => now()],
                ProposalState::FamilyMeeting => ['family_meeting_scheduled_at' => now()],
                ProposalState::Engaged => ['engaged_at' => now()],
                ProposalState::Closed => [
                    'closed_at' => now(),
                    'close_reason' => $closeReason,
                    'closed_by_id' => $actor->getKey(),
                ],
                ProposalState::Requested => [],
            };

            $locked->applyStateMachineTransition($to, $attributes);

            // Open supervised chat room automatically upon entering supervised_chat (wali must still join).
            if ($to === ProposalState::SupervisedChat) {
                $expirationDays = (int) config('chat.expiration_days', 14);

                SupervisedChat::query()->firstOrCreate(
                    ['proposal_id' => $locked->id],
                    [
                        'requester_id' => $locked->requester_id,
                        'recipient_id' => $locked->recipient_id,
                        'wali_id' => $locked->wali_id,
                        'wali_joined_at' => null,
                        'expires_at' => now()->addDays($expirationDays),
                        'closed_at' => null,
                    ],
                );
            }

            // Photo access and supervised chat end immediately when a proposal closes.
            if ($to === ProposalState::Closed) {
                ProposalPhotoRelease::query()
                    ->where('proposal_id', $locked->id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                SupervisedChat::query()
                    ->where('proposal_id', $locked->id)
                    ->whereNull('closed_at')
                    ->update(['closed_at' => now()]);
            }

            $auditMetadata = $metadata;
            if ($to === ProposalState::Closed && $closeReason !== null) {
                $auditMetadata['close_reason'] = $closeReason;
            }

            $this->auditLogger->record(
                action: 'proposal.transitioned',
                auditable: $locked,
                actor: $actor,
                fromState: $from->value,
                toState: $to->value,
                metadata: $auditMetadata,
            );

            return $locked->refresh();
        });
    }
}
