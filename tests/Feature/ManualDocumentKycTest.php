<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\IdentityVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManualDocumentKycTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.national_id_provider' => 'manual_document']);
    }

    public function test_seeker_can_verify_id_for_free_with_kebele_id_photo_and_moderator_can_inspect_with_audit_log(): void
    {
        Storage::fake('local');

        $seeker = User::factory()->unverifiedIdentity()->create();
        $moderator = User::factory()->moderator()->create();

        Sanctum::actingAs($seeker);

        // Missing ID front photo is rejected
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'KEB-AA-998877',
            'document_type' => 'kebele_id',
            'full_name' => 'Hana Tadesse',
            'date_of_birth' => '1997-08-20',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'national_id_verification_failed');

        // With clear ID front photo -> succeeds, encrypted at rest, private storage
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'KEB-AA-998877',
            'document_type' => 'kebele_id',
            'full_name' => 'Hana Tadesse',
            'date_of_birth' => '1997-08-20',
            'document_front' => UploadedFile::fake()->image('kebele-front.jpg', 800, 500),
            'document_back' => UploadedFile::fake()->image('kebele-back.jpg', 800, 500),
        ])
            ->assertOk()
            ->assertJsonPath('data.national_id_provider', 'manual_document')
            ->assertJsonPath('data.national_id_verified', true)
            ->assertJsonPath('data.age_verified_18_plus', true);

        $verification = IdentityVerification::query()->where('user_id', $seeker->id)->firstOrFail();
        $this->assertSame('kebele_id', $verification->id_document_type);
        Storage::disk('local')->assertExists($verification->id_document_front_path);
        Storage::disk('local')->assertExists($verification->id_document_back_path);

        // Encrypted in raw database
        $raw = DB::table('identity_verifications')->where('id', $verification->id)->first();
        $this->assertStringNotContainsString('KEB-AA-998877', (string) $raw->national_id_number_encrypted);

        // Seeker cannot access staff document preview endpoint (403)
        $this->get("/api/moderation/identity-verifications/{$verification->id}/document/front")
            ->assertForbidden();

        // Moderator can inspect front & back documents, and view is audit-logged
        Sanctum::actingAs($moderator);
        $this->get("/api/moderation/identity-verifications/{$verification->id}/document/front")
            ->assertOk();

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'moderation.viewed_id_document')
                ->where('actor_id', $moderator->id)
                ->where('auditable_id', $verification->id)
                ->exists()
        );
    }

    public function test_manual_document_kyc_still_enforces_18_plus_and_one_account_per_id(): void
    {
        Storage::fake('local');

        $minor = User::factory()->unverifiedIdentity()->create();
        $adult1 = User::factory()->unverifiedIdentity()->create();
        $adult2 = User::factory()->unverifiedIdentity()->create();

        // Under 18 is still rejected
        Sanctum::actingAs($minor);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'KEB-MINOR-01',
            'document_type' => 'kebele_id',
            'full_name' => 'Young Applicant',
            'date_of_birth' => CarbonImmutable::now()->subYears(16)->toDateString(),
            'document_front' => UploadedFile::fake()->image('id.jpg', 600, 400),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'underage_applicant');

        // One account per ID is still enforced
        Sanctum::actingAs($adult1);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'PASS-ET-445566',
            'document_type' => 'passport',
            'full_name' => 'Adult One',
            'date_of_birth' => '1994-05-10',
            'document_front' => UploadedFile::fake()->image('p1.jpg', 600, 400),
        ])->assertOk();

        Sanctum::actingAs($adult2);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'pass et 445566',
            'document_type' => 'passport',
            'full_name' => 'Adult Two',
            'date_of_birth' => '1994-05-10',
            'document_front' => UploadedFile::fake()->image('p2.jpg', 600, 400),
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'duplicate_national_id');
    }
}
