<?php

namespace App\Services\Identity;

use App\Contracts\SmsSenderInterface;
use Illuminate\Support\Facades\Log;

class LogSmsSender implements SmsSenderInterface
{
    public function sendOtp(string $phone, string $code): void
    {
        // Intentionally mask the OTP code in logs so secrets are not leaked in log aggregators.
        Log::info('Phone OTP dispatched.', [
            'phone_last4' => substr($phone, -4),
            'code_length' => strlen($code),
        ]);
    }
}
