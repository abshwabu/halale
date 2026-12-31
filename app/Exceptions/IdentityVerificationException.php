<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

class IdentityVerificationException extends DomainException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'identity_verification_error',
        public readonly int $statusCode = 422,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => $this->errorCode,
        ], $this->statusCode);
    }
}
