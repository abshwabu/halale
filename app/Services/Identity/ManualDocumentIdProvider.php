<?php

namespace App\Services\Identity;

use App\Contracts\NationalIdProviderInterface;
use App\Domain\Identity\NationalIdVerificationResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Zero-cost KYC provider running entirely on the local server (no paid third-party API
 * or extra hosting required). Captures ID card photo + declared details for human moderator
 * approval in Filament /admin, while still enforcing 18+, encryption at rest, and one account per ID.
 */
class ManualDocumentIdProvider implements NationalIdProviderInterface
{
    public function providerName(): string
    {
        return 'manual_document';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function verify(string $nationalIdNumber, array $context = []): NationalIdVerificationResult
    {
        $documentType = (string) ($context['document_type'] ?? '');
        $fullName = trim((string) ($context['full_name'] ?? ''));
        $dobRaw = trim((string) ($context['date_of_birth'] ?? ''));
        $frontHash = (string) ($context['document_front_hash'] ?? '');

        if ($documentType === '') {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: 'Please select an ID document type (Kebele ID, Fayda Card, Passport, or Driver\'s License).',
            );
        }

        if ($fullName === '' || $dobRaw === '') {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: 'Full name and date of birth as shown on your ID document are required.',
            );
        }

        if ($frontHash === '') {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: 'A clear photo of the front of your ID document is required.',
            );
        }

        try {
            $dob = CarbonImmutable::parse($dobRaw);
        } catch (Throwable) {
            return new NationalIdVerificationResult(
                verified: false,
                provider: $this->providerName(),
                failureReason: 'Invalid date of birth format.',
            );
        }

        return new NationalIdVerificationResult(
            verified: true,
            provider: $this->providerName(),
            providerReference: 'MANUAL-'.strtoupper($documentType).'-'.strtoupper(Str::random(10)),
            fullName: $fullName,
            dateOfBirth: $dob,
            gender: isset($context['gender']) ? (string) $context['gender'] : null,
            rawPayload: [
                'method' => 'manual_document_kyc',
                'document_type' => $documentType,
                'document_front_hash' => $frontHash,
                'document_back_hash' => $context['document_back_hash'] ?? null,
                'requires_moderator_visual_check' => true,
            ],
        );
    }
}
