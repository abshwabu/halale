<?php

namespace Tests\Feature;

use App\Enums\ProposalState;
use App\Exceptions\DirectStateMutationException;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClientCannotSetStateDirectlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_cannot_pass_state_when_creating_proposal(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();

        Sanctum::actingAs($requester);

        $this->postJson('/api/proposals', [
            'recipient_id' => $recipient->id,
            'intent_statement' => 'Attempting to jump directly to engaged state.',
            'state' => 'engaged',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['state']);

        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_client_cannot_pass_wali_id_when_creating_proposal(): void
    {
        $realWali = User::factory()->wali()->create();
        $spoofWali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($realWali)->create();

        Sanctum::actingAs($requester);

        $this->postJson('/api/proposals', [
            'recipient_id' => $recipient->id,
            'wali_id' => $spoofWali->id,
            'intent_statement' => 'Attempting to spoof wali_id.',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['wali_id']);
    }

    public function test_client_cannot_pass_state_on_transition_endpoints(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $proposal = app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        Sanctum::actingAs($recipient);
        $this->postJson("/api/proposals/{$proposal->id}/submit-to-wali", [
            'state' => 'engaged',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['state']);

        $this->assertSame(ProposalState::Requested, $proposal->refresh()->state);
    }

    public function test_no_direct_patch_or_put_endpoint_exists_for_proposals(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $proposal = app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        Sanctum::actingAs($requester);

        $this->patchJson("/api/proposals/{$proposal->id}", ['state' => 'engaged'])
            ->assertStatus(405);

        $this->putJson("/api/proposals/{$proposal->id}", ['state' => 'engaged'])
            ->assertStatus(405);
    }

    public function test_direct_eloquent_state_mutation_throws_exception(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $proposal = app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        $this->expectException(DirectStateMutationException::class);

        $proposal->state = ProposalState::WaliReview;
        $proposal->save();
    }

    public function test_direct_eloquent_creation_in_non_requested_state_throws_exception(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();

        $this->expectException(DirectStateMutationException::class);

        $proposal = new Proposal([
            'requester_id' => $requester->id,
            'recipient_id' => $recipient->id,
            'wali_id' => $wali->id,
            'intent_statement' => 'Invalid initial state.',
        ]);
        $proposal->state = ProposalState::Engaged;
        $proposal->save();
    }
}
