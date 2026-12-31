<?php

namespace Tests\Feature;

use App\Enums\ChatMessageStatus;
use App\Enums\IdentityVerificationStatus;
use App\Enums\ProposalState;
use App\Models\AuditLog;
use App\Models\IdentityVerification;
use App\Models\PermanentBan;
use App\Models\SeekerPhoto;
use App\Models\SupervisedChat;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ModerationPanelAndBansTest extends TestCase
{
    use RefreshDatabase;

    public function test_filament_panel_restricts_access_to_staff_and_requires_two_factor_login(): void
    {
        $seeker = User::factory()->maleSeeker()->create();
        $wali = User::factory()->wali()->create();
        $moderatorWithout2fa = User::factory()->moderator()->create();
        $moderatorWith2fa = User::factory()->moderator()->create();
        $moderatorWith2fa->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        // Seekers and walis are denied access to the Filament panel (403)
        $this->actingAs($seeker)->get('/admin')->assertForbidden();
        $this->actingAs($wali)->get('/admin')->assertForbidden();

        // Staff WITHOUT 2FA configured are redirected to mandatory 2FA setup
        $responseWithout2fa = $this->actingAs($moderatorWithout2fa)->get('/admin');
        $responseWithout2fa->assertRedirect();
        $this->assertStringContainsString('multi-factor', (string) $responseWithout2fa->headers->get('Location'));

        // Staff WITH 2FA configured can access the panel and all moderation queues
        $this->actingAs($moderatorWith2fa)->get('/admin')->assertOk();
        $this->actingAs($moderatorWith2fa)->get('/admin/identity-verifications')->assertOk();
        $this->actingAs($moderatorWith2fa)->get('/admin/held-chat-messages')->assertOk();
        $this->actingAs($moderatorWith2fa)->get('/admin/user-reports')->assertOk();
        $this->actingAs($moderatorWith2fa)->get('/admin/permanent-bans')->assertOk();
    }

    public function test_role_limited_personal_data_and_audit_logging_for_views_of_ids_chats_and_photos(): void
    {
        Storage::fake('local');

        $wali = User::factory()->wali()->create();
        $male = User::factory()->maleSeeker()->create();
        $female = User::factory()->seeker($wali)->create();

        $moderator = User::factory()->moderator()->create();
        $moderator->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        $admin = User::factory()->admin()->create();
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXQ');

        // Create an identity verification record with encrypted PII
        $verification = IdentityVerification::query()->create([
            'user_id' => $female->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-1234-5678-9012'),
            'national_id_number_encrypted' => 'FIN-1234-5678-9012',
            'verified_full_name_encrypted' => 'Fatima Zahra Ali',
            'verified_date_of_birth_encrypted' => '1996-05-12',
            'verified_age_years' => 30,
            'national_id_verified_at' => now(),
            'liveness_passed' => true,
            'liveness_selfie_path' => 'identity-selfies/test.jpg',
            'liveness_submitted_at' => now(),
            'submitted_at' => now(),
        ]);
        $verification->forceFill(['status' => IdentityVerificationStatus::UnderReview])->save();

        // 1. Moderator viewing ID record sees MASKED national ID & DOB, and view is logged
        $modView = $this->actingAs($moderator)->get("/admin/identity-verifications/{$verification->id}");
        $modView->assertOk();
        $modView->assertDontSee('FIN-1234-5678-9012');
        $modView->assertDontSee('1996-05-12');
        $modView->assertSee('9012');
        $modView->assertSee('1996-**-**');

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'moderation.viewed_identity_record')
                ->where('actor_id', $moderator->id)
                ->where('auditable_id', $verification->id)
                ->exists()
        );

        // 2. Admin viewing ID record sees full decrypted PII, and view is logged
        $adminView = $this->actingAs($admin)->get("/admin/identity-verifications/{$verification->id}");
        $adminView->assertOk();
        $adminView->assertSee('FIN-1234-5678-9012');
        $adminView->assertSee('1996-05-12');
        $adminView->assertSee('Fatima Zahra Ali');

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'moderation.viewed_identity_record')
                ->where('actor_id', $admin->id)
                ->where('auditable_id', $verification->id)
                ->exists()
        );

        // 3. Viewing held chat message in Filament AND viewing chat via API both log audit entries
        $service = app(ProposalService::class);
        $proposal = $service->create($male, $female, 'Serious marriage proposal.');
        $proposal = $service->submitToWali($proposal, $female);
        $proposal = $service->approveWali($proposal, $wali);

        $chat = SupervisedChat::query()->where('proposal_id', $proposal->id)->firstOrFail();
        $heldMessage = SupervisedChatMessage::query()->create([
            'chat_id' => $chat->id,
            'sender_id' => $male->id,
            'body' => 'Call me at +251911223344',
            'status' => ChatMessageStatus::HeldForModeration,
            'hold_reasons' => ['phone_number'],
            'created_at' => now(),
        ]);

        $this->actingAs($moderator)->get("/admin/held-chat-messages/{$heldMessage->id}")->assertOk();
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'moderation.viewed_chat_message')
                ->where('actor_id', $moderator->id)
                ->where('auditable_id', $heldMessage->id)
                ->exists()
        );

        Sanctum::actingAs($moderator);
        $this->getJson("/api/proposals/{$proposal->id}/chat/messages")->assertOk();
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'moderation.viewed_chat')
                ->where('actor_id', $moderator->id)
                ->where('auditable_id', $chat->id)
                ->exists()
        );

        // 4. Viewing a private photo as staff logs moderation.viewed_photo; seekers are forbidden
        Sanctum::actingAs($female);
        $photoId = $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('private.jpg', 300, 300),
            'is_primary' => true,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($male);
        $this->get("/api/moderation/photos/{$photoId}")->assertForbidden();

        Sanctum::actingAs($moderator);
        $this->get("/api/moderation/photos/{$photoId}")->assertOk();

        $photo = SeekerPhoto::query()->findOrFail($photoId);
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'moderation.viewed_photo')
                ->where('actor_id', $moderator->id)
                ->where('auditable_id', $photo->id)
                ->exists()
        );
    }

    public function test_user_reports_suspensions_and_permanent_bans_by_national_id_and_device(): void
    {
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-BANNED-ID',
                'full_name' => 'Banned Offender',
                'date_of_birth' => '1993-02-02',
                'gender' => 'male',
            ], 200),
        ]);

        $wali = User::factory()->wali()->create();
        $offender = User::factory()->maleSeeker()->create([
            'device_fingerprint' => 'offender-device-999',
        ]);
        $victim = User::factory()->seeker($wali)->create();
        $moderator = User::factory()->moderator()->create();

        // Offender has a verified National ID
        IdentityVerification::query()->create([
            'user_id' => $offender->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-BANNED-9999'),
            'verified_age_years' => 33,
            'national_id_verified_at' => now(),
        ]);

        $proposal = app(ProposalService::class)->create($offender, $victim, 'Proposal from offender.');

        // 1. Victim files a safety report
        Sanctum::actingAs($victim);
        $this->postJson('/api/reports', [
            'reported_user_id' => $offender->id,
            'proposal_id' => $proposal->id,
            'category' => 'harassment',
            'description' => 'Sent repeated off-platform harassment attempts.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open');

        // 2. Moderator suspends offender -> offender is immediately blocked (403)
        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/users/{$offender->id}/suspend", [
            'suspended_until' => now()->addDays(7)->toIso8601String(),
            'reason' => 'Pending harassment investigation.',
        ])->assertOk();

        Sanctum::actingAs($offender->refresh());
        $this->getJson('/api/seekers')
            ->assertForbidden()
            ->assertJsonPath('error', 'account_suspended');

        // 3. Moderator permanently bans offender -> captures National ID hash + device fingerprint and closes active proposal
        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/users/{$offender->id}/ban", [
            'reason' => 'Confirmed harassment violation.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.banned_by_national_id', true)
            ->assertJsonPath('data.banned_by_device', true);

        $this->assertSame(ProposalState::Closed, $proposal->refresh()->state);
        $this->assertSame(1, PermanentBan::query()->where('user_id', $offender->id)->count());

        // Banned offender gets 403 account_permanently_banned
        Sanctum::actingAs($offender->refresh());
        $this->getJson('/api/seekers')
            ->assertForbidden()
            ->assertJsonPath('error', 'account_permanently_banned');

        // 4. New alt account using the BANNED DEVICE fingerprint is blocked (403 device_permanently_banned)
        $altAccountSameDevice = User::factory()->maleSeeker()->create([
            'device_fingerprint' => 'offender-device-999',
        ]);
        Sanctum::actingAs($altAccountSameDevice);
        $this->getJson('/api/seekers')
            ->assertForbidden()
            ->assertJsonPath('error', 'device_permanently_banned');

        // Also blocked via X-Device-Fingerprint header even from a clean account
        $cleanAccount = User::factory()->maleSeeker()->create([
            'device_fingerprint' => 'clean-device-111',
        ]);
        Sanctum::actingAs($cleanAccount);
        $this->getJson('/api/seekers', ['X-Device-Fingerprint' => 'offender-device-999'])
            ->assertForbidden()
            ->assertJsonPath('error', 'device_permanently_banned');

        // 5. New alt account attempting to verify with the BANNED NATIONAL ID is blocked (403 national_id_permanently_banned)
        $altAccountSameId = User::factory()->unverifiedIdentity()->create([
            'device_fingerprint' => 'fresh-device-222',
        ]);
        Sanctum::actingAs($altAccountSameId);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'FIN-BANNED-9999',
        ])
            ->assertForbidden()
            ->assertJsonPath('error', 'national_id_permanently_banned');
    }
}
