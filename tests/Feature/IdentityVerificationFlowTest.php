<?php

namespace Tests\Feature;

use App\Contracts\SmsSenderInterface;
use App\Enums\IdentityVerificationStatus;
use App\Enums\MaritalStatus;
use App\Models\AuditLog;
use App\Models\IdentityVerification;
use App\Models\PhoneOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IdentityVerificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private ?string $lastOtpCode = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lastOtpCode = null;

        $this->app->instance(SmsSenderInterface::class, new class($this->lastOtpCode) implements SmsSenderInterface
        {
            public function __construct(private ?string &$capturedCode) {}

            public function sendOtp(string $phone, string $code): void
            {
                $this->capturedCode = $code;
            }
        });
    }

    public function test_full_identity_verification_workflow_with_fayda_and_moderator_approval(): void
    {
        Storage::fake('local');

        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-REF-2026-001',
                'full_name' => 'Amina Mohammed Hassan',
                'date_of_birth' => '1998-04-15',
                'gender' => 'female',
            ], 200),
        ]);

        $seeker = User::factory()->unverifiedIdentity()->create();
        $moderator = User::factory()->moderator()->create();

        Sanctum::actingAs($seeker);

        // Cannot submit before completing all 4 steps.
        $this->postJson('/api/identity/submit-for-review')
            ->assertUnprocessable()
            ->assertJsonPath('error', 'incomplete_verification');

        // 1. Phone OTP request & verify
        $this->postJson('/api/identity/phone/request-otp', [
            'phone' => '+251911223344',
        ])->assertAccepted();

        $this->assertNotNull($this->lastOtpCode);
        $this->assertSame(6, strlen($this->lastOtpCode));

        // Verify OTP code is hashed in database (never plaintext).
        $otpRecord = PhoneOtp::query()->where('user_id', $seeker->id)->firstOrFail();
        $this->assertNotSame($this->lastOtpCode, $otpRecord->code_hash);

        // Wrong OTP fails and increments attempts.
        $this->postJson('/api/identity/phone/verify-otp', [
            'phone' => '+251911223344',
            'code' => '000000',
        ])->assertUnprocessable()->assertJsonPath('error', 'invalid_otp');
        $this->assertSame(1, $otpRecord->refresh()->attempts);

        // Correct OTP succeeds.
        $this->postJson('/api/identity/phone/verify-otp', [
            'phone' => '+251911223344',
            'code' => $this->lastOtpCode,
        ])->assertOk();

        $this->assertTrue($seeker->refresh()->isPhoneVerified());

        // 2. National ID verification via Fayda provider
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'FIN-1234-5678-9012',
            'provider_otp' => '654321',
        ])
            ->assertOk()
            ->assertJsonPath('data.national_id_provider', 'fayda')
            ->assertJsonPath('data.national_id_verified', true)
            ->assertJsonPath('data.age_verified_18_plus', true);

        // 3. Liveness selfie upload (stored on private disk)
        $selfie = UploadedFile::fake()->image('liveness.jpg', 640, 480);
        $this->postJson('/api/identity/liveness-selfie', [
            'selfie' => $selfie,
            'challenge_token' => 'blink-turn-left-987654',
        ])
            ->assertOk()
            ->assertJsonPath('data.liveness_verified', true);

        $verification = IdentityVerification::query()->where('user_id', $seeker->id)->firstOrFail();
        Storage::disk('local')->assertExists($verification->liveness_selfie_path);

        // 4. Marital status declaration (married with 1 existing marriage)
        $this->postJson('/api/identity/marital-status', [
            'marital_status' => MaritalStatus::Married->value,
            'existing_marriages_count' => 1,
            'existing_marriages_details' => [
                [
                    'married_since_year' => 2021,
                    'spouse_aware' => true,
                    'dependents_count' => 1,
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.marital_status', 'married')
            ->assertJsonPath('data.existing_marriages_count', 1);

        // 5. Submit for manual moderator review
        $this->postJson('/api/identity/submit-for-review')
            ->assertOk()
            ->assertJsonPath('data.status', IdentityVerificationStatus::UnderReview->value);

        // Still NOT verified until a moderator manually approves!
        $this->assertFalse($seeker->refresh()->isIdentityVerified());

        // 6. Moderator reviews and approves
        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/identity-verifications/{$verification->id}/approve", [
            'note' => 'Selfie matches Fayda ID and marital declaration is complete.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', IdentityVerificationStatus::Approved->value);

        $this->assertTrue($seeker->refresh()->isIdentityVerified());
        $this->assertSame($moderator->id, $verification->refresh()->reviewed_by_id);

        // Audit logs recorded the full trail.
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'identity.approved')
                ->where('auditable_id', $verification->id)
                ->exists()
        );
    }

    public function test_moderator_rejection_keeps_user_unverified_and_allows_resubmission(): void
    {
        Storage::fake('local');
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-REF-REJ-001',
                'full_name' => 'Yusuf Ali',
                'date_of_birth' => '1995-07-10',
                'gender' => 'male',
            ], 200),
        ]);

        $seeker = User::factory()->unverifiedIdentity()->create();
        $moderator = User::factory()->moderator()->create();

        $this->completeAllStepsFor($seeker, '+251922334455', 'FIN-9999-8888-7777');

        $verification = IdentityVerification::query()->where('user_id', $seeker->id)->firstOrFail();

        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/identity-verifications/{$verification->id}/reject", [
            'reason' => 'Liveness selfie is blurry; please retake in good lighting.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', IdentityVerificationStatus::Rejected->value)
            ->assertJsonPath('data.rejection_reason', 'Liveness selfie is blurry; please retake in good lighting.');

        $this->assertFalse($seeker->refresh()->isIdentityVerified());

        // Seeker can retake selfie and resubmit.
        Sanctum::actingAs($seeker);
        $this->postJson('/api/identity/liveness-selfie', [
            'selfie' => UploadedFile::fake()->image('clear-selfie.jpg', 800, 600),
            'challenge_token' => 'retake-challenge-token-123',
        ])->assertOk();

        $this->postJson('/api/identity/submit-for-review')
            ->assertOk()
            ->assertJsonPath('data.status', IdentityVerificationStatus::UnderReview->value)
            ->assertJsonPath('data.rejection_reason', null);
    }

    public function test_marital_status_validation_enforces_existing_marriages_consistency(): void
    {
        $seeker = User::factory()->unverifiedIdentity()->create();
        Sanctum::actingAs($seeker);

        // Married with 0 existing marriages -> rejected
        $this->postJson('/api/identity/marital-status', [
            'marital_status' => 'married',
            'existing_marriages_count' => 0,
            'existing_marriages_details' => [],
        ])->assertUnprocessable();

        // Married with 4 existing marriages (exceeds Sharia max of 3 existing when seeking another) -> rejected
        $this->postJson('/api/identity/marital-status', [
            'marital_status' => 'married',
            'existing_marriages_count' => 4,
            'existing_marriages_details' => [
                ['married_since_year' => 2015, 'spouse_aware' => true, 'dependents_count' => 1],
                ['married_since_year' => 2017, 'spouse_aware' => true, 'dependents_count' => 1],
                ['married_since_year' => 2019, 'spouse_aware' => true, 'dependents_count' => 1],
                ['married_since_year' => 2021, 'spouse_aware' => true, 'dependents_count' => 1],
            ],
        ])->assertUnprocessable();

        // Never married with existing_marriages_count > 0 -> rejected
        $this->postJson('/api/identity/marital-status', [
            'marital_status' => 'never_married',
            'existing_marriages_count' => 1,
        ])->assertUnprocessable();

        // Never married with 0 existing marriages -> accepted
        $this->postJson('/api/identity/marital-status', [
            'marital_status' => 'never_married',
            'existing_marriages_count' => 0,
        ])
            ->assertOk()
            ->assertJsonPath('data.marital_status', 'never_married')
            ->assertJsonPath('data.existing_marriages_count', 0);
    }

    public function test_phone_otp_enforces_expiry_and_max_attempts(): void
    {
        $seeker = User::factory()->unverifiedIdentity()->create();
        Sanctum::actingAs($seeker);

        $this->postJson('/api/identity/phone/request-otp', ['phone' => '+251933445566'])
            ->assertAccepted();

        // Exhaust 5 attempts
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/identity/phone/verify-otp', [
                'phone' => '+251933445566',
                'code' => '999999',
            ])->assertUnprocessable()->assertJsonPath('error', 'invalid_otp');
        }

        // 6th attempt returns 429 even with the correct code
        $this->postJson('/api/identity/phone/verify-otp', [
            'phone' => '+251933445566',
            'code' => $this->lastOtpCode,
        ])->assertStatus(429)->assertJsonPath('error', 'otp_max_attempts_exceeded');

        // Request a fresh OTP, expire it, and verify expiry rejection
        $this->postJson('/api/identity/phone/request-otp', ['phone' => '+251933445566'])
            ->assertAccepted();

        PhoneOtp::query()->where('user_id', $seeker->id)->latest('id')->firstOrFail()
            ->forceFill(['expires_at' => now()->subMinute()])
            ->save();

        $this->postJson('/api/identity/phone/verify-otp', [
            'phone' => '+251933445566',
            'code' => $this->lastOtpCode,
        ])->assertUnprocessable()->assertJsonPath('error', 'otp_expired');
    }

    private function completeAllStepsFor(User $seeker, string $phone, string $nationalId): void
    {
        Sanctum::actingAs($seeker);

        $this->postJson('/api/identity/phone/request-otp', ['phone' => $phone])->assertAccepted();
        $this->postJson('/api/identity/phone/verify-otp', [
            'phone' => $phone,
            'code' => $this->lastOtpCode,
        ])->assertOk();

        $this->postJson('/api/identity/national-id', [
            'national_id_number' => $nationalId,
        ])->assertOk();

        $this->postJson('/api/identity/liveness-selfie', [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'challenge_token' => 'challenge-token-12345',
        ])->assertOk();

        $this->postJson('/api/identity/marital-status', [
            'marital_status' => 'never_married',
            'existing_marriages_count' => 0,
        ])->assertOk();

        $this->postJson('/api/identity/submit-for-review')->assertOk();
    }
}
