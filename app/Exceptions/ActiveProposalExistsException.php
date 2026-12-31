<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

class ActiveProposalExistsException extends DomainException
{
    public function __construct(string $message = 'A seeker may have only one active proposal at a time.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => 'active_proposal_exists',
        ], 409);
    }
}
