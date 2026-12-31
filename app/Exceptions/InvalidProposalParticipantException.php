<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

class InvalidProposalParticipantException extends DomainException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => 'invalid_proposal_participant',
        ], 422);
    }
}
