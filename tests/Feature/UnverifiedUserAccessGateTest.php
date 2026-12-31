<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnverifiedUserAccessGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_seeker_cannot_browse_seekers_or_proposals_or_send_proposals(): void
    {
        $wali = User::factory()->wali()->create();
        $unverifiedSeeker = User::factory()->unverifiedIdentity()->create();
        $verifiedRecipient = User::factory()->seeker($wali)->create();

        Sanctum::actingAs($unverifiedSeeker);

        // Cannot browse matchmaking seeker profiles
        $this->getJson('/api/seekers')->assertForbidden();

        // Cannot browse proposals
        $this->getJson('/api/proposals')->assertForbidden();

        // Cannot send proposals
        $this->postJson('/api/proposals', [
            'recipient_id' => $verifiedRecipient->id,
            'intent_statement' => 'Unverified user attempting to send a marriage proposal.',
        ])->assertForbidden();
    }

    public function test_verified_seeker_can_browse_only_verified_seekers_and_send_proposals(): void
    {
        $wali = User::factory()->wali()->create();
        $verifiedSeeker = User::factory()->seeker()->create();
        $verifiedMatch = User::factory()->seeker($wali)->create();
        $unverifiedSeeker = User::factory()->unverifiedIdentity($wali)->create();

        Sanctum::actingAs($verifiedSeeker);

        // Browse returns only verified seekers (excluding self and unverified seekers),
        // and never exposes phone, email, or national ID data.
        $browseResponse = $this->getJson('/api/seekers')->assertOk();
        $browseResponse->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $verifiedMatch->id)
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.phone')
            ->assertJsonMissingPath('data.0.national_id_number');

        // Can send a proposal to a verified seeker with a wali
        $this->postJson('/api/proposals', [
            'recipient_id' => $verifiedMatch->id,
            'intent_statement' => 'Serious Sharia-compliant marriage proposal.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.state', 'requested');

        // Cannot send a proposal to an unverified seeker
        $anotherVerifiedSeeker = User::factory()->seeker()->create();
        Sanctum::actingAs($anotherVerifiedSeeker);

        $this->postJson('/api/proposals', [
            'recipient_id' => $unverifiedSeeker->id,
            'intent_statement' => 'Attempting to propose to an unverified seeker.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'invalid_proposal_participant');
    }

    public function test_non_seekers_cannot_browse_seeker_matchmaking_directory(): void
    {
        $wali = User::factory()->wali()->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        foreach ([$wali, $moderator, $admin] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/seekers')->assertForbidden();
        }
    }
}
