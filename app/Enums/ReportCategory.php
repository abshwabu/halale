<?php

namespace App\Enums;

enum ReportCategory: string
{
    case Harassment = 'harassment';
    case IndecentBehavior = 'indecent_behavior';
    case FakeIdentity = 'fake_identity';
    case WaliFraud = 'wali_fraud';
    case OffPlatformSolicitation = 'off_platform_solicitation';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
