<?php

namespace App\Enums;

enum UserRole: string
{
    case Seeker = 'seeker';
    case Wali = 'wali';
    case Moderator = 'moderator';
    case Admin = 'admin';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
