<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

class ImmutableAuditLogException extends DomainException
{
    public function __construct(string $message = 'Audit logs are append-only and cannot be modified or deleted.')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => 'audit_log_immutable',
        ], 403);
    }
}
