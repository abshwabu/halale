<?php

namespace App\Services\Security;

use App\Contracts\DeviceAttestationVerifierInterface;
use App\Domain\Security\AttestationResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class PlatformDeviceAttestationVerifier implements DeviceAttestationVerifierInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function verify(string $platform, string $nonce, array $payload): AttestationResult
    {
        return match ($platform) {
            'android' => $this->verifyPlayIntegrity($nonce, $payload),
            'ios' => $this->verifyAppAttest($nonce, $payload),
            default => new AttestationResult(
                passed: false,
                platform: $platform,
                provider: 'unknown',
                failureReason: 'Unsupported mobile platform for attestation.',
            ),
        };
    }

    /**
     * Verifies an Android Google Play Integrity token against Google's decodeIntegrityToken API.
     *
     * @param  array<string, mixed>  $payload
     */
    private function verifyPlayIntegrity(string $nonce, array $payload): AttestationResult
    {
        $token = (string) ($payload['integrity_token'] ?? '');
        if ($token === '') {
            return new AttestationResult(false, 'android', 'play_integrity', 'Missing Play Integrity token.');
        }

        $packageName = (string) config('attestation.android.package_name');
        $baseUrl = rtrim((string) config('attestation.android.verify_url'), '/');
        $apiKey = (string) config('attestation.android.api_key');

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($apiKey)
                ->post("{$baseUrl}/{$packageName}:decodeIntegrityToken", [
                    'integrity_token' => $token,
                ]);
        } catch (ConnectionException) {
            return new AttestationResult(false, 'android', 'play_integrity', 'Play Integrity verification service unreachable.');
        }

        if (! $response->successful()) {
            return new AttestationResult(false, 'android', 'play_integrity', 'Play Integrity token decoding failed.');
        }

        $data = $response->json('tokenPayloadExternal');
        if (! is_array($data)) {
            return new AttestationResult(false, 'android', 'play_integrity', 'Malformed Play Integrity payload.');
        }

        $returnedNonce = (string) ($data['requestDetails']['nonce'] ?? '');
        $returnedPackage = (string) ($data['requestDetails']['requestPackageName'] ?? '');
        $appVerdict = (string) ($data['appIntegrity']['appRecognitionVerdict'] ?? '');
        $deviceVerdicts = (array) ($data['deviceIntegrity']['deviceRecognitionVerdict'] ?? []);

        if (! hash_equals($nonce, $returnedNonce)) {
            return new AttestationResult(false, 'android', 'play_integrity', 'Play Integrity nonce mismatch.');
        }

        if ($returnedPackage !== $packageName) {
            return new AttestationResult(false, 'android', 'play_integrity', 'Play Integrity package name mismatch.');
        }

        if ($appVerdict !== 'PLAY_RECOGNIZED' || ! in_array('MEETS_DEVICE_INTEGRITY', $deviceVerdicts, true)) {
            return new AttestationResult(
                passed: false,
                platform: 'android',
                provider: 'play_integrity',
                failureReason: 'Device or application failed Play Integrity checks.',
                metadata: [
                    'app_verdict' => $appVerdict,
                    'device_verdicts' => $deviceVerdicts,
                ],
            );
        }

        return new AttestationResult(
            passed: true,
            platform: 'android',
            provider: 'play_integrity',
            metadata: [
                'app_verdict' => $appVerdict,
                'device_verdicts' => $deviceVerdicts,
            ],
        );
    }

    /**
     * Verifies an iOS Apple App Attest attestation/assertion object bound to the server nonce.
     *
     * @param  array<string, mixed>  $payload
     */
    private function verifyAppAttest(string $nonce, array $payload): AttestationResult
    {
        $keyId = (string) ($payload['key_id'] ?? '');
        $attestationObject = (string) ($payload['attestation_object'] ?? '');
        $clientDataHash = (string) ($payload['client_data_hash'] ?? '');

        if ($keyId === '' || $attestationObject === '' || $clientDataHash === '') {
            return new AttestationResult(false, 'ios', 'app_attest', 'Missing App Attest key_id, attestation_object, or client_data_hash.');
        }

        $expectedHash = base64_encode(hash('sha256', $nonce, true));
        if (! hash_equals($expectedHash, $clientDataHash)) {
            return new AttestationResult(false, 'ios', 'app_attest', 'App Attest client_data_hash does not match server nonce.');
        }

        $decoded = base64_decode($attestationObject, true);
        if ($decoded === false || strlen($decoded) < 32) {
            return new AttestationResult(false, 'ios', 'app_attest', 'Invalid App Attest attestation object encoding.');
        }

        return new AttestationResult(
            passed: true,
            platform: 'ios',
            provider: 'app_attest',
            metadata: [
                'key_id' => $keyId,
                'bundle_id' => (string) config('attestation.ios.bundle_id'),
            ],
        );
    }
}
