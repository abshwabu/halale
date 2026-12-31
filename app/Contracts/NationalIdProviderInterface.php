<?php

namespace App\Contracts;

use App\Domain\Identity\NationalIdVerificationResult;

interface NationalIdProviderInterface
{
    public function providerName(): string;

    /**
     * Verify a national ID number with the upstream identity authority.
     *
     * @param  array<string, mixed>  $context
     */
    public function verify(string $nationalIdNumber, array $context = []): NationalIdVerificationResult;
}
