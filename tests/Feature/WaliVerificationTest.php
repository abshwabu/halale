<?php

namespace Tests\Feature;

use App\Contracts\SmsSenderInterface;
use App\Enums\IdentityVerificationStatus;
use App\Enums\WaliLinkStatus;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\WaliVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WaliVerificationTest extends TestCase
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

    public function test_female_seeker_cannot_receive_proposals_until_wali_is_separately_verified_and_approved(): void
    {
        Storage::fake('local');
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-WALI-001',
                'full_name' => 'Ibrahim Hassan',
                'date_of_birth' => '1972-06-10',
                'gender' => 'male',
            ], 200),
        ]);

        $maleSeeker = User::factory()->maleSeeker()->create();
        $femaleSeeker = User::factory()->femaleSeeker()->create([
            'device_fingerprint' => 'ward-device-aaa111',
        ]);
        $wali = User::factory()->wali()->create([
            'device_fingerprint' => null,
        ]);
        $moderator = User::factory()->moderator()->create();

        // 1. Male seeker cannot propose to female seeker with no wali -> 422
        Sanctum::actingAs($maleSeeker);
        $this->postJson('/api/proposals', [
            'recipient_id' => $femaleSeeker->id,
            'intent_statement' => 'Serious marriage proposal before wali is linked.',
        ])->assertUnprocessable();

        // 2. Female seeker links her father as wali
        Sanctum::actingAs($femaleSeeker);
        $this->postJson('/api/wali/link', [
            'wali_id' => $wali->id,
            'relationship' => 'father',
            'family_group_code' => 'FAM-IBRAHIM',
            'device_fingerprint' => 'ward-device-aaa111',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', WaliLinkStatus::Pending->value)
            ->assertJsonPath('data.relationship', 'father');

        // Still cannot receive proposals while wali is unverified.
        Sanctum::actingAs($maleSeeker);
        $this->postJson('/api/proposals', [
            'recipient_id' => $femaleSeeker->id,
            'intent_statement' => 'Serious marriage proposal while wali is pending.',
        ])->assertUnprocessable();

        // 3. Wali completes independent phone OTP (different phone from ward)
        Sanctum::actingAs($wali);
        $this->postJson('/api/identity/phone/request-otp', ['phone' => '+251944556677'])->assertAccepted();
        $this->postJson('/api/identity/phone/verify-otp', [
            'phone' => '+251944556677',
            'code' => $this->lastOtpCode,
        ])->assertOk();

        // 4. Wali completes independent National ID via Fayda (encrypted at rest)
        $this->postJson('/api/wali/verification/national-id', [
            'national_id_number' => 'FIN-WALI-1122-3344',
        ])
            ->assertOk()
            ->assertJsonPath('data.national_id_provider', 'fayda')
            ->assertJsonPath('data.national_id_verified', true);

        $rawWali = DB::table('wali_verifications')->where('user_id', $wali->id)->first();
        $this->assertNotNull($rawWali);
        $this->assertStringNotContainsString('FIN-WALI-1122-3344', (string) $rawWali->national_id_number_encrypted);

        // 5. Wali registers a DIFFERENT device from the ward
        $this->postJson('/api/wali/verification/device', [
            'device_fingerprint' => 'wali-device-bbb222',
        ])
            ->assertOk()
            ->assertJsonPath('data.device_verified', true);

        // 6. Wali submits for moderator review
        $this->postJson('/api/wali/verification/submit-for-review')
            ->assertOk()
            ->assertJsonPath('data.status', IdentityVerificationStatus::UnderReview->value);

        $waliVerification = WaliVerification::query()->where('user_id', $wali->id)->firstOrFail();

        // 7. Moderator cannot approve without recorded video call + consent
        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/wali-verifications/{$waliVerification->id}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('error', 'video_call_required');

        // 8. Moderator cannot record video call without explicit consent
        $this->postJson("/api/moderation/wali-verifications/{$waliVerification->id}/video-call", [
            'consent_given' => false,
            'recording' => UploadedFile::fake()->create('call.mp4', 1024, 'video/mp4'),
            'notes' => 'Wali declined recording consent.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'video_call_consent_required');

        // 9. Moderator records video call with explicit consent
        $this->postJson("/api/moderation/wali-verifications/{$waliVerification->id}/video-call", [
            'consent_given' => true,
            'recording' => UploadedFile::fake()->create('call.mp4', 1024, 'video/mp4'),
            'notes' => 'Verified father identity and relationship live on video call.',
        ])
            ->assertOk()
            ->assertJsonPath('data.video_call_completed', true)
            ->assertJsonPath('data.video_call_consent_given', true);

        $waliVerification->refresh();
        Storage::disk('local')->assertExists($waliVerification->video_call_recording_path);

        // 10. Moderator approves wali verification -> unlocks female seeker for proposals!
        $this->postJson("/api/moderation/wali-verifications/{$waliVerification->id}/approve", [
            'note' => 'All wali checks passed.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', IdentityVerificationStatus::Approved->value);

        $this->assertTrue($femaleSeeker->refresh()->hasVerifiedWali());
        $this->assertSame($wali->id, $femaleSeeker->wali_id);

        // 11. Now male seeker can send a proposal to the female seeker!
        Sanctum::actingAs($maleSeeker);
        $this->postJson('/api/proposals', [
            'recipient_id' => $femaleSeeker->id,
            'intent_statement' => 'Serious marriage proposal after wali verification.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.state', 'requested')
            ->assertJsonPath('data.wali_id', $wali->id);
    }

    public function test_wali_cannot_share_same_device_phone_or_national_id_as_ward(): void
    {
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-SHARED-ID',
                'full_name' => 'Shared Identity',
                'date_of_birth' => '1990-01-01',
                'gender' => 'male',
            ], 200),
        ]);

        $ward = User::factory()->femaleSeeker()->create([
            'phone' => '+251911000111',
            'phone_verified_at' => now(),
            'device_fingerprint' => 'shared-device-xyz999',
        ]);
        IdentityVerification::query()->create([
            'user_id' => $ward->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-WARD-0001'),
            'verified_age_years' => 26,
            'national_id_verified_at' => now(),
        ]);

        $wali = User::factory()->wali()->create([
            'device_fingerprint' => null,
        ]);

        // Ward links wali
        Sanctum::actingAs($ward);
        $this->postJson('/api/wali/link', [
            'wali_id' => $wali->id,
            'relationship' => 'brother',
        ])->assertCreated();

        // Wali tries to register the SAME device as ward -> 422
        Sanctum::actingAs($wali);
        $this->postJson('/api/wali/verification/device', [
            'device_fingerprint' => 'shared-device-xyz999',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'wali_same_device_as_ward');

        // Wali tries to verify using the SAME National ID as ward -> 422
        $this->postJson('/api/wali/verification/national-id', [
            'national_id_number' => 'FIN-WARD-0001',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'wali_same_national_id_as_ward');

        // Wali tries to request OTP using the SAME phone as ward -> 409 phone_already_in_use
        $this->postJson('/api/identity/phone/request-otp', [
            'phone' => '+251911000111',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'phone_already_in_use');
    }

    public function test_non_moderators_cannot_record_video_calls_or_approve_walis(): void
    {
        $wali = User::factory()->wali()->create();
        $seeker = User::factory()->femaleSeeker()->create();
        $verification = WaliVerification::query()->create(['user_id' => $wali->id]);

        foreach ([$wali, $seeker] as $unauthorized) {
            Sanctum::actingAs($unauthorized);

            $this->postJson("/api/moderation/wali-verifications/{$verification->id}/video-call", [
                'consent_given' => true,
                'recording' => UploadedFile::fake()->create('call.mp4', 100, 'video/mp4'),
            ])->assertForbidden();

            $this->postJson("/api/moderation/wali-verifications/{$verification->id}/approve")
                ->assertForbidden();

            $this->getJson('/api/moderation/compliance-flags')->assertForbidden();
        }
    }
}
