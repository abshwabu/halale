<?php

namespace App\Services\Chat;

use App\Enums\ChatMessageStatus;
use App\Enums\ProposalState;
use App\Exceptions\IdentityVerificationException;
use App\Models\Proposal;
use App\Models\SupervisedChat;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class SupervisedChatService
{
    public function __construct(
        private readonly ChatContentModerator $contentModerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function openForProposal(Proposal $proposal): SupervisedChat
    {
        $expirationDays = (int) config('chat.expiration_days', 14);

        return SupervisedChat::query()->firstOrCreate(
            ['proposal_id' => $proposal->id],
            [
                'requester_id' => $proposal->requester_id,
                'recipient_id' => $proposal->recipient_id,
                'wali_id' => $proposal->wali_id,
                'wali_joined_at' => null,
                'expires_at' => now()->addDays($expirationDays),
                'closed_at' => null,
            ],
        );
    }

    public function joinAsWali(Proposal $proposal, User $wali): SupervisedChat
    {
        if (! $proposal->isAssignedWali($wali)) {
            throw new IdentityVerificationException(
                'Only the assigned wali for this proposal may join the supervised chat.',
                'not_assigned_wali',
                403,
            );
        }

        if ($proposal->state !== ProposalState::SupervisedChat) {
            throw new IdentityVerificationException(
                'Supervised chat is only active when the proposal is in the supervised_chat state.',
                'chat_not_active',
                422,
            );
        }

        $chat = $this->openForProposal($proposal);

        if ($chat->isClosed() || $chat->isExpired()) {
            throw new IdentityVerificationException(
                'This supervised chat has expired or closed.',
                'chat_expired',
                422,
            );
        }

        return DB::transaction(function () use ($chat, $wali): SupervisedChat {
            if ($chat->wali_joined_at === null) {
                $chat->forceFill(['wali_joined_at' => now()])->save();

                $this->auditLogger->record(
                    action: 'chat.wali_joined',
                    auditable: $chat,
                    actor: $wali,
                    metadata: ['proposal_id' => $chat->proposal_id],
                );
            }

            return $chat->refresh();
        });
    }

    public function sendMessage(Proposal $proposal, User $sender, string $body): SupervisedChatMessage
    {
        $chat = SupervisedChat::query()->where('proposal_id', $proposal->id)->first();

        if ($chat === null || $proposal->state !== ProposalState::SupervisedChat) {
            throw new IdentityVerificationException(
                'Supervised chat is not active for this proposal.',
                'chat_not_active',
                422,
            );
        }

        if (! $chat->isParticipant($sender)) {
            throw new IdentityVerificationException(
                'Only the two seekers and the assigned wali may participate in this chat.',
                'not_chat_participant',
                403,
            );
        }

        if ($chat->isClosed()) {
            throw new IdentityVerificationException(
                'This supervised chat is closed.',
                'chat_closed',
                422,
            );
        }

        if ($chat->isExpired()) {
            throw new IdentityVerificationException(
                'This supervised chat has expired and no longer accepts messages.',
                'chat_expired',
                422,
            );
        }

        if (! $chat->hasWaliJoined()) {
            throw new IdentityVerificationException(
                'Sending messages is blocked until the assigned wali has joined the supervised chat.',
                'wali_not_joined',
                422,
            );
        }

        $holdReasons = $this->contentModerator->analyze($body);
        $status = $holdReasons === []
            ? ChatMessageStatus::Delivered
            : ChatMessageStatus::HeldForModeration;

        return DB::transaction(function () use ($chat, $sender, $body, $status, $holdReasons): SupervisedChatMessage {
            $message = SupervisedChatMessage::create([
                'chat_id' => $chat->id,
                'sender_id' => $sender->id,
                'body' => $body,
                'status' => $status,
                'hold_reasons' => $holdReasons,
                'created_at' => now(),
            ]);

            if ($status === ChatMessageStatus::HeldForModeration) {
                $this->auditLogger->record(
                    action: 'chat.message_held',
                    auditable: $message,
                    actor: $sender,
                    metadata: [
                        'chat_id' => $chat->id,
                        'proposal_id' => $chat->proposal_id,
                        'hold_reasons' => $holdReasons,
                    ],
                );
            }

            return $message->refresh();
        });
    }

    public function approveHeldMessage(SupervisedChatMessage $message, User $moderator, ?string $notes = null): SupervisedChatMessage
    {
        return DB::transaction(function () use ($message, $moderator, $notes): SupervisedChatMessage {
            /** @var SupervisedChatMessage $locked */
            $locked = SupervisedChatMessage::query()->whereKey($message->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== ChatMessageStatus::HeldForModeration) {
                throw new IdentityVerificationException(
                    'Only messages held for moderation can be approved.',
                    'invalid_message_status',
                    422,
                );
            }

            $locked->forceFill([
                'status' => ChatMessageStatus::Delivered,
                'moderated_by_id' => $moderator->id,
                'moderated_at' => now(),
                'moderation_notes' => $notes,
            ])->save();

            $this->auditLogger->record(
                action: 'chat.message_approved',
                auditable: $locked,
                actor: $moderator,
                fromState: ChatMessageStatus::HeldForModeration->value,
                toState: ChatMessageStatus::Delivered->value,
                metadata: array_filter(['notes' => $notes], static fn ($v) => $v !== null),
            );

            return $locked->refresh();
        });
    }

    public function rejectHeldMessage(SupervisedChatMessage $message, User $moderator, string $notes): SupervisedChatMessage
    {
        return DB::transaction(function () use ($message, $moderator, $notes): SupervisedChatMessage {
            /** @var SupervisedChatMessage $locked */
            $locked = SupervisedChatMessage::query()->whereKey($message->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== ChatMessageStatus::HeldForModeration) {
                throw new IdentityVerificationException(
                    'Only messages held for moderation can be rejected.',
                    'invalid_message_status',
                    422,
                );
            }

            $locked->forceFill([
                'status' => ChatMessageStatus::Rejected,
                'moderated_by_id' => $moderator->id,
                'moderated_at' => now(),
                'moderation_notes' => $notes,
            ])->save();

            $this->auditLogger->record(
                action: 'chat.message_rejected',
                auditable: $locked,
                actor: $moderator,
                fromState: ChatMessageStatus::HeldForModeration->value,
                toState: ChatMessageStatus::Rejected->value,
                metadata: ['notes' => $notes],
            );

            return $locked->refresh();
        });
    }
}
