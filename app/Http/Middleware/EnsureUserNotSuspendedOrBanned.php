<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Moderation\ModerationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserNotSuspendedOrBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            if ($user->isBanned()) {
                return response()->json([
                    'message' => 'This account has been permanently banned.',
                    'error' => 'account_permanently_banned',
                ], 403);
            }

            if ($user->isSuspended()) {
                return response()->json([
                    'message' => 'This account is currently suspended.',
                    'error' => 'account_suspended',
                    'suspended_until' => $user->suspended_until?->toIso8601String(),
                ], 403);
            }

            if (ModerationService::isDeviceBanned($user->device_fingerprint)) {
                return response()->json([
                    'message' => 'This device has been permanently banned.',
                    'error' => 'device_permanently_banned',
                ], 403);
            }
        }

        $headerDevice = $request->header('X-Device-Fingerprint');
        if (is_string($headerDevice) && ModerationService::isDeviceBanned($headerDevice)) {
            return response()->json([
                'message' => 'This device has been permanently banned.',
                'error' => 'device_permanently_banned',
            ], 403);
        }

        return $next($request);
    }
}
