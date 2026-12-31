<?php

namespace Tests\Unit;

use App\Domain\Proposal\ProposalStateMachine;
use App\Enums\ProposalState;
use App\Exceptions\InvalidProposalTransitionException;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProposalStateMachineTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: ProposalState, 1: ProposalState}>
     */
    public static function allowedTransitionProvider(): array
    {
        return [
            'requested -> wali_review' => [ProposalState::Requested, ProposalState::WaliReview],
            'requested -> closed' => [ProposalState::Requested, ProposalState::Closed],
            'wali_review -> supervised_chat' => [ProposalState::WaliReview, ProposalState::SupervisedChat],
            'wali_review -> closed' => [ProposalState::WaliReview, ProposalState::Closed],
            'supervised_chat -> family_meeting' => [ProposalState::SupervisedChat, ProposalState::FamilyMeeting],
            'supervised_chat -> closed' => [ProposalState::SupervisedChat, ProposalState::Closed],
            'family_meeting -> engaged' => [ProposalState::FamilyMeeting, ProposalState::Engaged],
            'family_meeting -> closed' => [ProposalState::FamilyMeeting, ProposalState::Closed],
        ];
    }

    /**
     * Generates all 28 forbidden (from, to) state pairs across the 6x6 matrix.
     *
     * @return array<string, array{0: ProposalState, 1: ProposalState}>
     */
    public static function forbiddenTransitionProvider(): array
    {
        $cases = [];

        foreach (ProposalStateMachine::allForbiddenTransitions() as [$from, $to]) {
            $cases["{$from->value} -> {$to->value}"] = [$from, $to];
        }

        return $cases;
    }

    public function test_forbidden_transition_matrix_is_complete(): void
    {
        $totalStates = count(ProposalState::cases());
        $allowedCount = count(self::allowedTransitionProvider());
        $forbiddenCount = count(ProposalStateMachine::allForbiddenTransitions());

        $this->assertSame(6, $totalStates);
        $this->assertSame(8, $allowedCount);
        $this->assertSame(28, $forbiddenCount);
        $this->assertSame($totalStates * $totalStates, $allowedCount + $forbiddenCount);
    }

    #[DataProvider('allowedTransitionProvider')]
    public function test_allowed_transitions_are_permitted_by_state_machine(ProposalState $from, ProposalState $to): void
    {
        $machine = app(ProposalStateMachine::class);

        $this->assertTrue($machine->canTransition($from, $to));
    }

    #[DataProvider('forbiddenTransitionProvider')]
    public function test_every_forbidden_transition_is_rejected_by_state_machine(ProposalState $from, ProposalState $to): void
    {
        $machine = app(ProposalStateMachine::class);
        $this->assertFalse($machine->canTransition($from, $to));

        [$proposal, $wali] = $this->createProposalInState($from);
        $auditCountBefore = AuditLog::query()->count();

        try {
            $machine->transition($proposal, $to, $wali);
            $this->fail("Expected InvalidProposalTransitionException for {$from->value} -> {$to->value}.");
        } catch (InvalidProposalTransitionException $e) {
            $this->assertSame($from, $e->from);
            $this->assertSame($to, $e->to);
        }

        $this->assertSame($from, $proposal->refresh()->state);
        $this->assertSame($auditCountBefore, AuditLog::query()->count());
    }

    #[DataProvider('forbiddenTransitionProvider')]
    public function test_postgresql_trigger_rejects_every_non_self_forbidden_transition(ProposalState $from, ProposalState $to): void
    {
        if ($from === $to) {
            $this->assertTrue(true);

            return;
        }

        [$proposal] = $this->createProposalInState($from);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage("Forbidden proposal state transition from {$from->value} to {$to->value}");

        DB::table('proposals')
            ->where('id', $proposal->id)
            ->update(['state' => $to->value]);
    }

    /**
     * Advances a freshly created proposal legitimately to the target state.
     *
     * @return array{0: Proposal, 1: User}
     */
    private function createProposalInState(ProposalState $targetState): array
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();

        $service = app(ProposalService::class);
        $proposal = $service->create($requester, $recipient, 'Seeking a Sharia-compliant marriage with family involvement.');

        $path = match ($targetState) {
            ProposalState::Requested => [],
            ProposalState::WaliReview => [ProposalState::WaliReview],
            ProposalState::SupervisedChat => [ProposalState::WaliReview, ProposalState::SupervisedChat],
            ProposalState::FamilyMeeting => [ProposalState::WaliReview, ProposalState::SupervisedChat, ProposalState::FamilyMeeting],
            ProposalState::Engaged => [ProposalState::WaliReview, ProposalState::SupervisedChat, ProposalState::FamilyMeeting, ProposalState::Engaged],
            ProposalState::Closed => [ProposalState::Closed],
        };

        $machine = app(ProposalStateMachine::class);
        foreach ($path as $step) {
            $actor = $step === ProposalState::WaliReview ? $recipient : $wali;
            $proposal = $machine->transition(
                proposal: $proposal,
                to: $step,
                actor: $actor,
                closeReason: $step === ProposalState::Closed ? 'Withdrawn during setup' : null,
            );
        }

        return [$proposal, $wali];
    }
}
