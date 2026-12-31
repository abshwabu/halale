<?php

namespace App\Enums;

enum WaliRelationship: string
{
    case Father = 'father';
    case PaternalGrandfather = 'paternal_grandfather';
    case Brother = 'brother';
    case PaternalUncle = 'paternal_uncle';
    case Son = 'son';
    case ApprovedImam = 'approved_imam';

    /**
     * Family relationships eligible for standard wali linking (excludes approved_imam,
     * which must go through the moderator-reviewed imam request path).
     *
     * @return list<string>
     */
    public static function familyValues(): array
    {
        return [
            self::Father->value,
            self::PaternalGrandfather->value,
            self::Brother->value,
            self::PaternalUncle->value,
            self::Son->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $rel): string => $rel->value, self::cases());
    }
}
