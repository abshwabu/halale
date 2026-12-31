<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

class DirectStateMutationException extends DomainException
{
    public function __construct(string $message = 'Proposal state cannot be mutated directly; use the server-side state machine.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => 'direct_state_mutation_forbidden',
        ], 422);
    }
}
