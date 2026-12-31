<?php

namespace App\Services\Identity;

use App\Contracts\SmsSenderInterface;
use App\Exceptions\IdentityVerificationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Dispatches OTP SMS through a self-hosted Android SMS Gateway app running on a local phone
 * with a SIM card (zero third-party SaaS subscription).
 *
 * Supports:
 * - "smsgate" (capcom6/android-sms-gateway local server: POST /message with Basic Auth)
 * - "traccar" (Traccar SMS Gateway: POST / with Authorization token)
 */
class AndroidSmsGatewaySender implements SmsSenderInterface
{
    public function sendOtp(string $phone, string $code): void
    {
        $format = strtolower((string) config('identity.sms.android_gateway.format', 'smsgate'));
        $url = (string) config('identity.sms.android_gateway.url', 'http://127.0.0.1:8080/message');
        $timeout = (int) config('identity.sms.android_gateway.timeout_seconds', 10);

        $message = "Your Nikah verification code is {$code}. It expires in ".config('identity.otp.ttl_minutes', 10).' minutes. Do not share this code.';

        try {
            $request = Http::timeout($timeout)->acceptJson();

            if ($format === 'traccar') {
                $token = (string) config('identity.sms.android_gateway.token', '');
                if ($token !== '') {
                    $request = $request->withHeaders(['Authorization' => $token]);
                }

                $response = $request->post($url, [
                    'to' => $phone,
                    'message' => $message,
                ]);
            } else {
                $username = (string) config('identity.sms.android_gateway.username', '');
                $password = (string) config('identity.sms.android_gateway.password', '');
                if ($username !== '' || $password !== '') {
                    $request = $request->withBasicAuth($username, $password);
                }

                $response = $request->post($url, [
                    'message' => $message,
                    'phoneNumbers' => [$phone],
                ]);
            }
        } catch (ConnectionException) {
            throw new IdentityVerificationException(
                'Android SMS Gateway is unreachable. Ensure the gateway app is running and USB/Wi-Fi forwarding is active.',
                'sms_gateway_unreachable',
                503,
            );
        }

        if (! $response->successful()) {
            Log::warning('Android SMS Gateway rejected OTP dispatch.', [
                'format' => $format,
                'status' => $response->status(),
                'phone_last4' => substr($phone, -4),
            ]);

            throw new IdentityVerificationException(
                'Failed to dispatch OTP via Android SMS Gateway.',
                'sms_delivery_failed',
                503,
            );
        }

        Log::info('Phone OTP dispatched via Android SMS Gateway.', [
            'format' => $format,
            'phone_last4' => substr($phone, -4),
        ]);
    }
}
