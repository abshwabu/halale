<?php

namespace Tests\Feature;

use App\Contracts\NationalIdProviderInterface;
use App\Domain\Identity\NationalIdVerificationResult;
use App\Models\AuditLog;
use App\Models\IdentityVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IdentityRulesAndEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_one_account_per_national_id_across_formats_and_database(): void
    {
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-REF-DUP',
                'full_name' => 'Bilal Ahmed',
                'date_of_birth' => '1994-03-20',
                'gender' => 'male',
            ], 200),
        ]);

        $seeker1 = User::factory()->unverifiedIdentity()->create();
        $seeker2 = User::factory()->unverifiedIdentity()->create();

        // Seeker 1 claims Fayda ID FIN-5555-6666-7777
        Sanctum::actingAs($seeker1);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'FIN-5555-6666-7777',
        ])->assertOk();

        // Seeker 2 tries the same ID with different casing/spacing -> 409 Conflict
        Sanctum::actingAs($seeker2);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'fin 555566667777',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'duplicate_national_id');

        // Defense-in-depth: raw PostgreSQL insert with the same blind-index hash fails.
        $existingHash = IdentityVerification::query()
            ->where('user_id', $seeker1->id)
            ->value('national_id_hash');

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('identity_verifications')->insert([
            'user_id' => User::factory()->unverifiedIdentity()->create()->id,
            'status' => 'pending',
            'national_id_provider' => 'fayda',
            'national_id_hash' => $existingHash,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_underage_applicant_is_rejected_and_database_enforces_18_plus(): void
    {
        $seventeenYearsAgo = CarbonImmutable::now()->subYears(17)->subMonths(6)->toDateString();

        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-REF-MINOR',
                'full_name' => 'Minor Applicant',
                'date_of_birth' => $seventeenYearsAgo,
                'gender' => 'male',
            ], 200),
        ]);

        $seeker = User::factory()->unverifiedIdentity()->create();
        Sanctum::actingAs($seeker);

        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'FIN-0000-1111-2222',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'underage_applicant');

        $verification = IdentityVerification::query()->where('user_id', $seeker->id)->firstOrFail();
        $this->assertNull($verification->national_id_verified_at);
        $this->assertNull($verification->national_id_hash);

        // PostgreSQL CHECK constraint also blocks verified_age_years < 18 directly.
        $this->expectException(QueryException::class);
        DB::table('identity_verifications')
            ->where('id', $verification->id)
            ->update(['verified_age_years' => 17]);
    }

    public function test_national_id_data_and_marital_details_are_encrypted_at_rest(): void
    {
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-REF-ENC-001',
                'full_name' => 'Khadija Omar',
                'date_of_birth' => '1996-11-05',
                'gender' => 'female',
                'secret_token' => 'fayda-sensitive-claim',
            ], 200),
        ]);

        $seeker = User::factory()->unverifiedIdentity()->create();
        Sanctum::actingAs($seeker);

        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'FIN-7777-8888-9999',
        ])->assertOk();

        $this->postJson('/api/identity/marital-status', [
            'marital_status' => 'married',
            'existing_marriages_count' => 1,
            'existing_marriages_details' => [
                [
                    'married_since_year' => 2020,
                    'spouse_aware' => true,
                    'dependents_count' => 2,
                ],
            ],
        ])->assertOk();

        // Inspect raw database row directly (bypassing Eloquent casts).
        $raw = DB::table('identity_verifications')->where('user_id', $seeker->id)->first();
        $this->assertNotNull($raw);

        $this->assertStringNotContainsString('FIN-7777-8888-9999', (string) $raw->national_id_number_encrypted);
        $this->assertStringNotContainsString('Khadija Omar', (string) $raw->verified_full_name_encrypted);
        $this->assertStringNotContainsString('1996-11-05', (string) $raw->verified_date_of_birth_encrypted);
        $this->assertStringNotContainsString('fayda-sensitive-claim', (string) $raw->provider_payload_encrypted);
        $this->assertStringNotContainsString('2020', (string) $raw->existing_marriages_details_encrypted);

        // Eloquent transparently decrypts for authorized server-side usage.
        $model = IdentityVerification::query()->where('user_id', $seeker->id)->firstOrFail();
        $this->assertSame('FIN-7777-8888-9999', $model->national_id_number_encrypted);
        $this->assertSame('Khadija Omar', $model->verified_full_name_encrypted);
        $this->assertSame('1996-11-05', $model->verified_date_of_birth_encrypted);
    }

    public function test_access_to_decrypted_id_data_is_strictly_restricted_and_audited(): void
    {
        Http::fake([
            '*/kyc/verify' => Http::response([
                'verified' => true,
                'reference_id' => 'FAYDA-REF-ACCESS',
                'full_name' => 'Zainab Ibrahim',
                'date_of_birth' => '1997-02-14',
                'gender' => 'female',
            ], 200),
        ]);

        $seeker = User::factory()->unverifiedIdentity()->create();
        $otherSeeker = User::factory()->seeker()->create();
        $wali = User::factory()->wali()->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        Sanctum::actingAs($seeker);
        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'FIN-1010-2020-3030',
        ])->assertOk();

        $verification = IdentityVerification::query()->where('user_id', $seeker->id)->firstOrFail();

        // Owner's own status endpoint never leaks plaintext national ID or DOB.
        $statusResponse = $this->getJson('/api/identity/status')->assertOk();
        $statusResponse->assertJsonMissingPath('data.national_id_number')
            ->assertJsonMissingPath('data.verified_date_of_birth')
            ->assertJsonMissingPath('data.verified_full_name')
            ->assertJsonMissingPath('data.liveness_selfie_path');

        // Seekers (including owner) and walis are forbidden from moderation/sensitive endpoints.
        foreach ([$seeker, $otherSeeker, $wali] as $unauthorized) {
            Sanctum::actingAs($unauthorized);
            $this->getJson('/api/moderation/identity-verifications')->assertForbidden();
            $this->getJson("/api/moderation/identity-verifications/{$verification->id}")->assertForbidden();
            $this->postJson("/api/moderation/identity-verifications/{$verification->id}/approve")->assertForbidden();
            $this->postJson("/api/moderation/identity-verifications/{$verification->id}/reject", [
                'reason' => 'Unauthorized rejection attempt.',
            ])->assertForbidden();
        }

        // Moderator list endpoint returns redacted summary (no national_id_number).
        Sanctum::actingAs($moderator);
        $this->getJson('/api/moderation/identity-verifications')
            ->assertOk()
            ->assertJsonMissingPath('data.0.national_id_number');

        // Moderator detail endpoint returns decrypted ID data AND logs sensitive data access.
        $this->getJson("/api/moderation/identity-verifications/{$verification->id}")
            ->assertOk()
            ->assertJsonPath('data.national_id_number', 'FIN-1010-2020-3030')
            ->assertJsonPath('data.verified_full_name', 'Zainab Ibrahim')
            ->assertJsonPath('data.verified_date_of_birth', '1997-02-14');

        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'identity.sensitive_data_accessed')
                ->where('actor_id', $moderator->id)
                ->where('auditable_id', $verification->id)
                ->exists()
        );

        // Admin can also review sensitive ID data.
        Sanctum::actingAs($admin);
        $this->getJson("/api/moderation/identity-verifications/{$verification->id}")
            ->assertOk()
            ->assertJsonPath('data.national_id_number', 'FIN-1010-2020-3030');
    }

    public function test_national_id_provider_is_swappable_behind_interface(): void
    {
        $this->app->instance(NationalIdProviderInterface::class, new class implements NationalIdProviderInterface
        {
            public function providerName(): string
            {
                return 'custom_provider';
            }

            public function verify(string $nationalIdNumber, array $context = []): NationalIdVerificationResult
            {
                return new NationalIdVerificationResult(
                    verified: true,
                    provider: 'custom_provider',
                    providerReference: 'CUSTOM-REF-42',
                    fullName: 'Tariq Hassan',
                    dateOfBirth: CarbonImmutable::parse('1992-08-01'),
                    gender: 'male',
                    rawPayload: ['source' => 'custom'],
                );
            }
        });

        $seeker = User::factory()->unverifiedIdentity()->create();
        Sanctum::actingAs($seeker);

        $this->postJson('/api/identity/national-id', [
            'national_id_number' => 'CUST-99887766',
        ])
            ->assertOk()
            ->assertJsonPath('data.national_id_provider', 'custom_provider')
            ->assertJsonPath('data.national_id_verified', true);
    }
}
