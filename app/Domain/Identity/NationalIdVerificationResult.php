<?php

namespace App\Domain\Identity;

use Carbon\CarbonImmutable;

final readonly class NationalIdVerificationResult
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public bool $verified,
        public string $provider,
        public ?string $providerReference = null,
        public ?string $fullName = null,
        public ?CarbonImmutable $dateOfBirth = null,
        public ?string $gender = null,
        public array $rawPayload = [],
        public ?string $failureReason = null,
    ) {}

    public function ageInYears(?CarbonImmutable $asOf = null): ?int
    {
        if ($this->dateOfBirth === null) {
            return null;
        }

        $reference = $asOf ?? CarbonImmutable::now();

        return (int) $this->dateOfBirth->diffInYears($reference);
    }
}
