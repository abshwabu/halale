<?php

namespace App\Services\Identity;

use App\Contracts\NationalIdProviderInterface;
use App\Domain\Identity\NationalIdVerificationResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class FaydaNationalIdProvider implements NationalIdProviderInterface
{
    public function providerName(): string
    {
        return 'fayda';
    }

    /**
     * Verifies a Fayda FIN/FAN national ID against the Fayda KYC API.
     *
     * @param  array<string, mixed>  $context
     */
    public function verify(string $nationalIdNumber, array $context = []): NationalIdVerificationResult
    {
        $baseUrl = rtrim((string) config('identity.providers.fayda.base_url'), '/');
        $apiKey = (string) config('identity.providers.fayda.api_key');
        $timeout = (int) config('identity.providers.fayda.timeout_seconds', 10);

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken($apiKey)
                ->post("{$baseUrl}/kyc/verify", [
                    'fin' => $nationalIdNumber,
                    'otp' => $context['provider_otp'] ?? null,
                ]);
        } catch (ConnectionException $e) {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: 'Fayda verification service is currently unreachable.',
            );
        }

        if (! $response->successful()) {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: (string) ($response->json('message') ?? 'Fayda verification rejected the ID.'),
            );
        }

        $data = $response->json();
        if (! is_array($data) || ! ($data['verified'] ?? false) || empty($data['date_of_birth'])) {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: (string) ($data['message'] ?? 'Fayda returned an incomplete verification response.'),
            );
        }

        return new NationalIdVerificationResult(
            verified: true,
            provider: $this->providerName(),
            providerReference: isset($data['reference_id']) ? (string) $data['reference_id'] : null,
            fullName: isset($data['full_name']) ? (string) $data['full_name'] : null,
            dateOfBirth: CarbonImmutable::parse((string) $data['date_of_birth']),
            gender: isset($data['gender']) ? (string) $data['gender'] : null,
            rawPayload: $data,
        );
    }
}
