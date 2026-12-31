<?php

namespace App\Enums;

enum MaritalStatus: string
{
    case NeverMarried = 'never_married';
    case Divorced = 'divorced';
    case Widowed = 'widowed';
    case Married = 'married';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
