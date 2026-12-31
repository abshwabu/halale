<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Moderation\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:128'],
            'device_fingerprint' => ['nullable', 'string', 'max:128'],
        ]);

        $deviceFingerprint = $validated['device_fingerprint'] ?? $request->header('X-Device-Fingerprint');
        if (is_string($deviceFingerprint) && ModerationService::isDeviceBanned($deviceFingerprint)) {
            return response()->json([
                'message' => 'This device has been permanently banned.',
                'error' => 'device_permanently_banned',
            ], 403);
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $validated['email'])->first();

        if ($user === null || ! Hash::check((string) $validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
                'error' => 'invalid_credentials',
            ], 401);
        }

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

        $token = $user->createToken((string) ($validated['device_name'] ?? 'mobile-app'))->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role?->value,
                ],
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
