<?php

namespace App\Http\Resources;

use App\Domain\Proposal\ProposalStateMachine;
use App\Enums\ProposalState;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Proposal
 */
class ProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $machine = app(ProposalStateMachine::class);

        $allowedActions = [];
        if ($viewer !== null) {
            $gate = Gate::forUser($viewer);
            $proposal = $this->resource;

            if ($gate->allows('submitToWali', $proposal) && $machine->canTransition($proposal->state, ProposalState::WaliReview)) {
                $allowedActions[] = 'submit_to_wali';
            }
            if ($gate->allows('approveWali', $proposal) && $machine->canTransition($proposal->state, ProposalState::SupervisedChat)) {
                $allowedActions[] = 'wali_approve';
            }
            if ($gate->allows('advanceToFamilyMeeting', $proposal) && $machine->canTransition($proposal->state, ProposalState::FamilyMeeting)) {
                $allowedActions[] = 'family_meeting';
            }
            if ($gate->allows('confirmEngagement', $proposal) && $machine->canTransition($proposal->state, ProposalState::Engaged)) {
                $allowedActions[] = 'engage';
            }
            if ($gate->allows('close', $proposal) && $machine->canTransition($proposal->state, ProposalState::Closed)) {
                $allowedActions[] = 'close';
            }
            if ($proposal->state !== ProposalState::Closed && $proposal->involvesSeeker($viewer)) {
                $allowedActions[] = 'approve_photos_seeker';
            }
            if ($proposal->state !== ProposalState::Closed && $proposal->isAssignedWali($viewer)) {
                $allowedActions[] = 'approve_photos_wali';
            }
            if ($proposal->state === ProposalState::SupervisedChat && $proposal->isAssignedWali($viewer)) {
                $allowedActions[] = 'join_chat';
            }
            if ($proposal->state === ProposalState::SupervisedChat && ($proposal->involvesSeeker($viewer) || $proposal->isAssignedWali($viewer))) {
                $allowedActions[] = 'open_chat';
            }
        }

        return [
            'id' => $this->id,
            'requester_id' => $this->requester_id,
            'recipient_id' => $this->recipient_id,
            'wali_id' => $this->wali_id,
            'state' => $this->state->value,
            'intent_statement' => $this->intent_statement,
            'close_reason' => $this->close_reason,
            'closed_by_id' => $this->closed_by_id,
            'wali_reviewed_at' => $this->wali_reviewed_at?->toIso8601String(),
            'supervised_chat_started_at' => $this->supervised_chat_started_at?->toIso8601String(),
            'family_meeting_scheduled_at' => $this->family_meeting_scheduled_at?->toIso8601String(),
            'engaged_at' => $this->engaged_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'allowed_actions' => $allowedActions,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
