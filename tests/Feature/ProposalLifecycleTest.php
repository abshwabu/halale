<?php

namespace Tests\Feature;

use App\Enums\ProposalState;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProposalLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_happy_path_lifecycle_to_engaged(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();

        // 1. Seeker initiates proposal -> requested
        Sanctum::actingAs($requester);
        $createResponse = $this->postJson('/api/proposals', [
            'recipient_id' => $recipient->id,
            'intent_statement' => 'I intend serious nikah with full involvement of both families.',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.state', 'requested')
            ->assertJsonPath('data.requester_id', $requester->id)
            ->assertJsonPath('data.recipient_id', $recipient->id)
            ->assertJsonPath('data.wali_id', $wali->id);

        $proposalId = $createResponse->json('data.id');

        // 2. Recipient submits to wali -> wali_review
        Sanctum::actingAs($recipient);
        $this->postJson("/api/proposals/{$proposalId}/submit-to-wali", [
            'note' => 'Please review this brother for me.',
        ])
            ->assertOk()
            ->assertJsonPath('data.state', 'wali_review');

        // 3. Assigned wali approves -> supervised_chat
        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposalId}/wali-approve", [
            'note' => 'Background verified, supervised chat approved.',
        ])
            ->assertOk()
            ->assertJsonPath('data.state', 'supervised_chat');

        // 4. Assigned wali advances -> family_meeting
        $this->postJson("/api/proposals/{$proposalId}/family-meeting", [
            'note' => 'Families agreed to meet in person.',
        ])
            ->assertOk()
            ->assertJsonPath('data.state', 'family_meeting');

        // 5. Assigned wali confirms engagement -> engaged
        $this->postJson("/api/proposals/{$proposalId}/engage", [
            'note' => 'Alhamdulillah, both families agreed on engagement.',
        ])
            ->assertOk()
            ->assertJsonPath('data.state', 'engaged');

        $proposal = Proposal::query()->findOrFail($proposalId);
        $this->assertNotNull($proposal->wali_reviewed_at);
        $this->assertNotNull($proposal->supervised_chat_started_at);
        $this->assertNotNull($proposal->family_meeting_scheduled_at);
        $this->assertNotNull($proposal->engaged_at);
        $this->assertNull($proposal->closed_at);

        // Verify 5 immutable audit log entries were appended in order.
        $logs = AuditLog::query()
            ->where('auditable_id', $proposalId)
            ->orderBy('id')
            ->get();

        $this->assertCount(5, $logs);
        $this->assertSame(
            [
                [null, 'requested'],
                ['requested', 'wali_review'],
                ['wali_review', 'supervised_chat'],
                ['supervised_chat', 'family_meeting'],
                ['family_meeting', 'engaged'],
            ],
            $logs->map(fn (AuditLog $log) => [$log->from_state, $log->to_state])->all()
        );
    }

    /**
     * @return array<string, array{0: ProposalState}>
     */
    public static function activeStatesProvider(): array
    {
        return [
            'requested' => [ProposalState::Requested],
            'wali_review' => [ProposalState::WaliReview],
            'supervised_chat' => [ProposalState::SupervisedChat],
            'family_meeting' => [ProposalState::FamilyMeeting],
        ];
    }

    #[DataProvider('activeStatesProvider')]
    public function test_active_proposal_can_be_closed_from_any_non_terminal_state(ProposalState $fromState): void
    {
        [$proposal, $requester, $recipient, $wali] = $this->createProposalAtState($fromState);

        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal->id}/close", [
            'reason' => 'Not compatible after discussion.',
        ])
            ->assertOk()
            ->assertJsonPath('data.state', 'closed')
            ->assertJsonPath('data.close_reason', 'Not compatible after discussion.')
            ->assertJsonPath('data.closed_by_id', $wali->id);

        $this->assertSame(ProposalState::Closed, $proposal->refresh()->state);
        $this->assertNotNull($proposal->closed_at);
    }

    /**
     * Every forbidden endpoint action from every state (using the actor authorized for that endpoint).
     *
     * @return array<string, array{0: ProposalState, 1: string, 2: string, 3: array<string, mixed>}>
     */
    public static function forbiddenEndpointTransitionsProvider(): array
    {
        return [
            // From requested (only submit-to-wali and close are allowed)
            'requested -> supervised_chat' => [ProposalState::Requested, 'wali-approve', 'wali', []],
            'requested -> family_meeting' => [ProposalState::Requested, 'family-meeting', 'wali', []],
            'requested -> engaged' => [ProposalState::Requested, 'engage', 'wali', []],

            // From wali_review (only wali-approve and close are allowed)
            'wali_review -> wali_review' => [ProposalState::WaliReview, 'submit-to-wali', 'recipient', []],
            'wali_review -> family_meeting' => [ProposalState::WaliReview, 'family-meeting', 'wali', []],
            'wali_review -> engaged' => [ProposalState::WaliReview, 'engage', 'wali', []],

            // From supervised_chat (only family-meeting and close are allowed)
            'supervised_chat -> wali_review' => [ProposalState::SupervisedChat, 'submit-to-wali', 'recipient', []],
            'supervised_chat -> supervised_chat' => [ProposalState::SupervisedChat, 'wali-approve', 'wali', []],
            'supervised_chat -> engaged' => [ProposalState::SupervisedChat, 'engage', 'wali', []],

            // From family_meeting (only engage and close are allowed)
            'family_meeting -> wali_review' => [ProposalState::FamilyMeeting, 'submit-to-wali', 'recipient', []],
            'family_meeting -> supervised_chat' => [ProposalState::FamilyMeeting, 'wali-approve', 'wali', []],
            'family_meeting -> family_meeting' => [ProposalState::FamilyMeeting, 'family-meeting', 'wali', []],

            // From engaged (terminal: nothing allowed)
            'engaged -> wali_review' => [ProposalState::Engaged, 'submit-to-wali', 'recipient', []],
            'engaged -> supervised_chat' => [ProposalState::Engaged, 'wali-approve', 'wali', []],
            'engaged -> family_meeting' => [ProposalState::Engaged, 'family-meeting', 'wali', []],
            'engaged -> engaged' => [ProposalState::Engaged, 'engage', 'wali', []],
            'engaged -> closed' => [ProposalState::Engaged, 'close', 'wali', ['reason' => 'Cannot close engaged']],

            // From closed (terminal: nothing allowed)
            'closed -> wali_review' => [ProposalState::Closed, 'submit-to-wali', 'recipient', []],
            'closed -> supervised_chat' => [ProposalState::Closed, 'wali-approve', 'wali', []],
            'closed -> family_meeting' => [ProposalState::Closed, 'family-meeting', 'wali', []],
            'closed -> engaged' => [ProposalState::Closed, 'engage', 'wali', []],
            'closed -> closed' => [ProposalState::Closed, 'close', 'wali', ['reason' => 'Already closed']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('forbiddenEndpointTransitionsProvider')]
    public function test_forbidden_api_transitions_return_422_and_do_not_mutate_state(
        ProposalState $startState,
        string $endpoint,
        string $actorKey,
        array $payload,
    ): void {
        [$proposal, $requester, $recipient, $wali] = $this->createProposalAtState($startState);
        $actor = match ($actorKey) {
            'requester' => $requester,
            'recipient' => $recipient,
            'wali' => $wali,
        };

        Sanctum::actingAs($actor);
        $this->postJson("/api/proposals/{$proposal->id}/{$endpoint}", $payload)
            ->assertUnprocessable()
            ->assertJsonPath('error', 'invalid_proposal_transition')
            ->assertJsonPath('from_state', $startState->value);

        $this->assertSame($startState, $proposal->refresh()->state);
    }

    /**
     * @return array{0: Proposal, 1: User, 2: User, 3: User}
     */
    private function createProposalAtState(ProposalState $targetState): array
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();

        $service = app(ProposalService::class);
        $proposal = $service->create($requester, $recipient, 'Serious marriage proposal with family involvement.');

        if ($targetState === ProposalState::Closed) {
            $proposal = $service->close($proposal, $wali, 'Closed during setup.');

            return [$proposal, $requester, $recipient, $wali];
        }

        if ($targetState !== ProposalState::Requested) {
            $proposal = $service->submitToWali($proposal, $recipient);
        }

        if (in_array($targetState, [ProposalState::SupervisedChat, ProposalState::FamilyMeeting, ProposalState::Engaged], true)) {
            $proposal = $service->approveWali($proposal, $wali);
        }

        if (in_array($targetState, [ProposalState::FamilyMeeting, ProposalState::Engaged], true)) {
            $proposal = $service->advanceToFamilyMeeting($proposal, $wali);
        }

        if ($targetState === ProposalState::Engaged) {
            $proposal = $service->confirmEngagement($proposal, $wali);
        }

        return [$proposal, $requester, $recipient, $wali];
    }
}
