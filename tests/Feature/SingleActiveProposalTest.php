<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SingleActiveProposalTest extends TestCase
{
    use RefreshDatabase;

    public function test_requester_with_active_proposal_cannot_create_second_proposal(): void
    {
        $wali1 = User::factory()->wali()->create();
        $wali2 = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient1 = User::factory()->seeker($wali1)->create();
        $recipient2 = User::factory()->seeker($wali2)->create();

        app(ProposalService::class)->create($requester, $recipient1, 'First serious marriage intent.');

        Sanctum::actingAs($requester);
        $this->postJson('/api/proposals', [
            'recipient_id' => $recipient2->id,
            'intent_statement' => 'Second marriage intent should be rejected.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'active_proposal_exists');
    }

    public function test_requester_with_active_proposal_cannot_receive_another_proposal(): void
    {
        $wali1 = User::factory()->wali()->create();
        $wali2 = User::factory()->wali()->create();
        $seekerA = User::factory()->seeker($wali2)->create();
        $seekerB = User::factory()->seeker($wali1)->create();
        $seekerC = User::factory()->seeker()->create();

        app(ProposalService::class)->create($seekerA, $seekerB, 'Seeker A proposes to Seeker B.');

        Sanctum::actingAs($seekerC);
        $this->postJson('/api/proposals', [
            'recipient_id' => $seekerA->id,
            'intent_statement' => 'Seeker C tries to propose to already-active Seeker A.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'active_proposal_exists');
    }

    public function test_recipient_with_active_proposal_cannot_create_or_receive_another(): void
    {
        $wali1 = User::factory()->wali()->create();
        $wali2 = User::factory()->wali()->create();
        $seekerA = User::factory()->seeker()->create();
        $seekerB = User::factory()->seeker($wali1)->create();
        $seekerC = User::factory()->seeker($wali2)->create();

        app(ProposalService::class)->create($seekerA, $seekerB, 'Seeker A proposes to Seeker B.');

        // Seeker B (active recipient) tries to propose to Seeker C -> 409
        Sanctum::actingAs($seekerB);
        $this->postJson('/api/proposals', [
            'recipient_id' => $seekerC->id,
            'intent_statement' => 'Seeker B tries to initiate another proposal.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'active_proposal_exists');

        // Seeker C tries to propose to Seeker B -> 409
        Sanctum::actingAs($seekerC);
        $this->postJson('/api/proposals', [
            'recipient_id' => $seekerB->id,
            'intent_statement' => 'Seeker C tries to propose to active Seeker B.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'active_proposal_exists');
    }

    public function test_engaged_seeker_cannot_start_another_proposal(): void
    {
        $wali1 = User::factory()->wali()->create();
        $wali2 = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient1 = User::factory()->seeker($wali1)->create();
        $recipient2 = User::factory()->seeker($wali2)->create();

        $service = app(ProposalService::class);
        $proposal = $service->create($requester, $recipient1, 'Serious marriage proposal.');
        $proposal = $service->submitToWali($proposal, $recipient1);
        $proposal = $service->approveWali($proposal, $wali1);
        $proposal = $service->advanceToFamilyMeeting($proposal, $wali1);
        $service->confirmEngagement($proposal, $wali1);

        Sanctum::actingAs($requester);
        $this->postJson('/api/proposals', [
            'recipient_id' => $recipient2->id,
            'intent_statement' => 'Engaged seeker cannot initiate a second proposal.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'active_proposal_exists');
    }

    public function test_seekers_can_start_new_proposal_after_previous_one_is_closed(): void
    {
        $wali1 = User::factory()->wali()->create();
        $wali2 = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient1 = User::factory()->seeker($wali1)->create();
        $recipient2 = User::factory()->seeker($wali2)->create();

        $service = app(ProposalService::class);
        $first = $service->create($requester, $recipient1, 'First serious marriage proposal.');
        $service->close($first, $requester, 'Mutually decided not to proceed.');

        Sanctum::actingAs($requester);
        $this->postJson('/api/proposals', [
            'recipient_id' => $recipient2->id,
            'intent_statement' => 'New serious marriage proposal after closure.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.state', 'requested');
    }

    public function test_postgresql_partial_unique_index_blocks_duplicate_active_proposal_on_raw_insert(): void
    {
        $wali1 = User::factory()->wali()->create();
        $wali2 = User::factory()->wali()->create();
        $seekerA = User::factory()->seeker($wali2)->create();
        $seekerB = User::factory()->seeker($wali1)->create();
        $seekerC = User::factory()->seeker()->create();

        app(ProposalService::class)->create($seekerA, $seekerB, 'Active proposal.');

        $this->expectException(UniqueConstraintViolationException::class);

        // Even bypassing the service layer, PostgreSQL trigger + partial unique index blocks it.
        DB::table('proposals')->insert([
            'requester_id' => $seekerC->id,
            'recipient_id' => $seekerA->id,
            'wali_id' => $wali2->id,
            'state' => 'requested',
            'intent_statement' => 'Bypassing service layer must still fail in Postgres.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
