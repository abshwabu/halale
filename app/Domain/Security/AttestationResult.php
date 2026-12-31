<?php

namespace App\Domain\Security;

final readonly class AttestationResult
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public bool $passed,
        public string $platform,
        public string $provider,
        public ?string $failureReason = null,
        public array $metadata = [],
    ) {}
}
