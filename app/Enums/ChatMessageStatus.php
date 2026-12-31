<?php

namespace App\Enums;

enum ChatMessageStatus: string
{
    case Delivered = 'delivered';
    case HeldForModeration = 'held_for_moderation';
    case Rejected = 'rejected';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
