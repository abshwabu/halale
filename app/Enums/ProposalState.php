<?php

namespace App\Enums;

enum ProposalState: string
{
    case Requested = 'requested';
    case WaliReview = 'wali_review';
    case SupervisedChat = 'supervised_chat';
    case FamilyMeeting = 'family_meeting';
    case Engaged = 'engaged';
    case Closed = 'closed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $state): string => $state->value, self::cases());
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Engaged, self::Closed => true,
            default => false,
        };
    }

    public function isActive(): bool
    {
        return ! $this->isTerminal();
    }

    /**
     * A seeker cannot initiate or receive another proposal while they have an
     * active or engaged proposal. Only a closed proposal frees their slot.
     */
    public function blocksNewProposals(): bool
    {
        return $this !== self::Closed;
    }
}
