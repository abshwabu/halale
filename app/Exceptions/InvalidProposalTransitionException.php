<?php

namespace App\Exceptions;

use App\Enums\ProposalState;
use DomainException;
use Illuminate\Http\JsonResponse;

class InvalidProposalTransitionException extends DomainException
{
    public function __construct(
        public readonly ProposalState $from,
        public readonly ProposalState $to,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? sprintf(
                'Forbidden proposal state transition from "%s" to "%s".',
                $from->value,
                $to->value,
            )
        );
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => 'invalid_proposal_transition',
            'from_state' => $this->from->value,
            'to_state' => $this->to->value,
        ], 422);
    }
}
