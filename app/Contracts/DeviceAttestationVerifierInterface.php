<?php

namespace App\Contracts;

use App\Domain\Security\AttestationResult;

interface DeviceAttestationVerifierInterface
{
    /**
     * Verifies a platform device attestation payload (Google Play Integrity on Android
     * or Apple App Attest on iOS) bound to a server-issued single-use nonce.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verify(string $platform, string $nonce, array $payload): AttestationResult;
}
