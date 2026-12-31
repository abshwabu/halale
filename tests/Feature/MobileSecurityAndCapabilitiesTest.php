<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileSecurityAndCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_computes_authoritative_capabilities_for_each_role_and_state(): void
    {
        $unverified = User::factory()->unverifiedIdentity()->create();
        $verifiedMale = User::factory()->maleSeeker()->create();
        $femaleWithoutWali = User::factory()->femaleSeeker()->create();
        $wali = User::factory()->wali()->create();

        Sanctum::actingAs($unverified);
        $this->getJson('/api/me/capabilities')
            ->assertOk()
            ->assertJsonPath('data.permissions.can_browse_seekers', false)
            ->assertJsonPath('data.permissions.can_send_proposals', false);

        Sanctum::actingAs($verifiedMale);
        $this->getJson('/api/me/capabilities')
            ->assertOk()
            ->assertJsonPath('data.permissions.can_browse_seekers', true)
            ->assertJsonPath('data.permissions.can_send_proposals', true)
            ->assertJsonPath('data.permissions.can_link_wali', false);

        Sanctum::actingAs($femaleWithoutWali);
        $this->getJson('/api/me/capabilities')
            ->assertOk()
            ->assertJsonPath('data.permissions.can_link_wali', true)
            ->assertJsonPath('data.permissions.can_request_imam', true);

        Sanctum::actingAs($wali);
        $this->getJson('/api/me/capabilities')
            ->assertOk()
            ->assertJsonPath('data.permissions.can_verify_as_wali', true)
            ->assertJsonPath('data.permissions.can_supervise_proposals', true)
            ->assertJsonPath('data.permissions.can_browse_seekers', false);
    }

    public function test_proposal_resource_exposes_server_computed_allowed_actions_per_viewer(): void
    {
        $wali = User::factory()->wali()->create();
        $male = User::factory()->maleSeeker()->create();
        $female = User::factory()->seeker($wali)->create();

        $service = app(ProposalService::class);
        $proposal = $service->create($male, $female, 'Serious marriage proposal.');

        // In requested state: recipient sees submit_to_wali, requester does not
        Sanctum::actingAs($female);
        $femaleActions = $this->getJson("/api/proposals/{$proposal->id}")
            ->assertOk()
            ->json('data.allowed_actions');
        $this->assertContains('submit_to_wali', $femaleActions);
        $this->assertNotContains('wali_approve', $femaleActions);

        Sanctum::actingAs($male);
        $maleActions = $this->getJson("/api/proposals/{$proposal->id}")
            ->assertOk()
            ->json('data.allowed_actions');
        $this->assertNotContains('submit_to_wali', $maleActions);
        $this->assertNotContains('wali_approve', $maleActions);

        // Advance to wali_review: wali sees wali_approve
        $service->submitToWali($proposal, $female);
        Sanctum::actingAs($wali);
        $waliActions = $this->getJson("/api/proposals/{$proposal->id}")
            ->assertOk()
            ->json('data.allowed_actions');
        $this->assertContains('wali_approve', $waliActions);
    }

    public function test_android_play_integrity_challenge_and_single_use_nonce_verification(): void
    {
        $user = User::factory()->maleSeeker()->create();
        Sanctum::actingAs($user);

        $nonce = $this->postJson('/api/security/attestation/challenge')
            ->assertOk()
            ->json('data.nonce');

        Http::fake([
            '*:decodeIntegrityToken' => Http::response([
                'tokenPayloadExternal' => [
                    'requestDetails' => [
                        'nonce' => $nonce,
                        'requestPackageName' => 'com.nikah.app',
                    ],
                    'appIntegrity' => [
                        'appRecognitionVerdict' => 'PLAY_RECOGNIZED',
                    ],
                    'deviceIntegrity' => [
                        'deviceRecognitionVerdict' => ['MEETS_DEVICE_INTEGRITY'],
                    ],
                ],
            ], 200),
        ]);

        // Valid Play Integrity token succeeds
        $this->postJson('/api/security/attestation/verify', [
            'platform' => 'android',
            'nonce' => $nonce,
            'device_fingerprint' => 'android-dev-123456',
            'integrity_token' => 'valid-play-integrity-jwt',
        ])
            ->assertOk()
            ->assertJsonPath('data.attested', true)
            ->assertJsonPath('data.provider', 'play_integrity');

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'security.device_attested')
                ->where('actor_id', $user->id)
                ->exists()
        );

        // Replaying the same single-use nonce is rejected (422)
        $this->postJson('/api/security/attestation/verify', [
            'platform' => 'android',
            'nonce' => $nonce,
            'device_fingerprint' => 'android-dev-123456',
            'integrity_token' => 'valid-play-integrity-jwt',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'invalid_attestation_nonce');
    }

    public function test_ios_app_attest_verification_and_screen_capture_event_logging(): void
    {
        $user = User::factory()->maleSeeker()->create();
        Sanctum::actingAs($user);

        // 1. Valid App Attest passes
        $nonce = $this->postJson('/api/security/attestation/challenge')
            ->assertOk()
            ->json('data.nonce');

        $validHash = base64_encode(hash('sha256', $nonce, true));
        $attestationObj = base64_encode(str_repeat('A', 64));

        $this->postJson('/api/security/attestation/verify', [
            'platform' => 'ios',
            'nonce' => $nonce,
            'device_fingerprint' => 'ios-dev-987654',
            'key_id' => 'ios-key-id-001',
            'attestation_object' => $attestationObj,
            'client_data_hash' => $validHash,
        ])
            ->assertOk()
            ->assertJsonPath('data.attested', true)
            ->assertJsonPath('data.provider', 'app_attest');

        // 2. Mismatched client_data_hash fails (403) and logs failure
        $nonce2 = $this->postJson('/api/security/attestation/challenge')->assertOk()->json('data.nonce');
        $this->postJson('/api/security/attestation/verify', [
            'platform' => 'ios',
            'nonce' => $nonce2,
            'device_fingerprint' => 'ios-dev-987654',
            'key_id' => 'ios-key-id-001',
            'attestation_object' => $attestationObj,
            'client_data_hash' => base64_encode('wrong-hash'),
        ])
            ->assertForbidden()
            ->assertJsonPath('error', 'device_attestation_failed');

        // 3. iOS screen capture event is audited
        $this->postJson('/api/security/screen-capture-event', [
            'platform' => 'ios',
            'event_type' => 'screenshot',
            'screen_name' => 'watermarked_photo_viewer',
        ])->assertCreated();

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'security.screen_capture_detected')
                ->where('actor_id', $user->id)
                ->exists()
        );
    }
}
