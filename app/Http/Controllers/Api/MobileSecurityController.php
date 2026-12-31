<?php

namespace App\Http\Controllers\Api;

use App\Contracts\DeviceAttestationVerifierInterface;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Moderation\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class MobileSecurityController extends Controller
{
    public function __construct(
        private readonly DeviceAttestationVerifierInterface $verifier,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Authoritative server-computed permission capabilities for the Flutter client.
     * The client renders UI strictly from these flags and never makes permission decisions itself.
     */
    public function capabilities(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'user_id' => $user->id,
                'role' => $user->role?->value,
                'gender' => $user->gender?->value,
                'phone_verified' => $user->isPhoneVerified(),
                'identity_verified' => $user->isIdentityVerified(),
                'has_verified_wali' => $user->hasVerifiedWali(),
                'permissions' => [
                    'can_browse_seekers' => Gate::forUser($user)->allows('browse-seekers'),
                    'can_send_proposals' => Gate::forUser($user)->allows('create', Proposal::class),
                    'can_link_wali' => $user->isSeeker() && $user->isFemale() && ! $user->hasVerifiedWali(),
                    'can_request_imam' => $user->isSeeker() && $user->isFemale() && ! $user->hasVerifiedWali(),
                    'can_verify_as_wali' => $user->isWali(),
                    'can_supervise_proposals' => $user->isWali(),
                    'can_file_reports' => ! $user->isBanned() && ! $user->isSuspended(),
                ],
            ],
        ]);
    }

    /**
     * Issues a single-use cryptographic nonce for Android Play Integrity or iOS App Attest.
     */
    public function issueAttestationChallenge(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $nonce = base64_encode(random_bytes(32));
        $ttl = (int) config('attestation.nonce_ttl_seconds', 300);

        Cache::put($this->nonceCacheKey($user->id, $nonce), true, $ttl);

        return response()->json([
            'data' => [
                'nonce' => $nonce,
                'expires_in_seconds' => $ttl,
                'android_cloud_project_number' => config('attestation.android.cloud_project_number'),
            ],
        ]);
    }

    /**
     * Verifies a Play Integrity (Android) or App Attest (iOS) attestation bound to a server nonce.
     */
    public function verifyAttestation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:android,ios'],
            'nonce' => ['required', 'string', 'min:16', 'max:256'],
            'device_fingerprint' => ['required', 'string', 'min:8', 'max:128'],
            'integrity_token' => ['required_if:platform,android', 'nullable', 'string'],
            'key_id' => ['required_if:platform,ios', 'nullable', 'string'],
            'attestation_object' => ['required_if:platform,ios', 'nullable', 'string'],
            'client_data_hash' => ['required_if:platform,ios', 'nullable', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $nonce = (string) $validated['nonce'];
        $cacheKey = $this->nonceCacheKey($user->id, $nonce);

        if (! Cache::pull($cacheKey)) {
            return response()->json([
                'message' => 'Attestation challenge nonce is invalid or expired.',
                'error' => 'invalid_attestation_nonce',
            ], 422);
        }

        if (ModerationService::isDeviceBanned((string) $validated['device_fingerprint'])) {
            return response()->json([
                'message' => 'This device has been permanently banned.',
                'error' => 'device_permanently_banned',
            ], 403);
        }

        $result = $this->verifier->verify((string) $validated['platform'], $nonce, $validated);

        if (! $result->passed) {
            $this->auditLogger->record(
                action: 'security.attestation_failed',
                auditable: $user,
                actor: $user,
                metadata: [
                    'platform' => $result->platform,
                    'provider' => $result->provider,
                    'reason' => $result->failureReason,
                ],
            );

            return response()->json([
                'message' => $result->failureReason ?? 'Device attestation failed.',
                'error' => 'device_attestation_failed',
                'provider' => $result->provider,
            ], 403);
        }

        $this->auditLogger->record(
            action: 'security.device_attested',
            auditable: $user,
            actor: $user,
            metadata: array_merge($result->metadata, [
                'platform' => $result->platform,
                'provider' => $result->provider,
            ]),
        );

        return response()->json([
            'data' => [
                'attested' => true,
                'platform' => $result->platform,
                'provider' => $result->provider,
                'verified_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Records iOS screen-capture / screenshot detection events reported by the Flutter client.
     */
    public function reportScreenCaptureEvent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:ios,android'],
            'event_type' => ['required', 'string', 'in:screenshot,screen_recording_started,screen_recording_stopped'],
            'screen_name' => ['required', 'string', 'max:128'],
            'proposal_id' => ['nullable', 'integer', 'exists:proposals,id'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $this->auditLogger->record(
            action: 'security.screen_capture_detected',
            auditable: $user,
            actor: $user,
            metadata: $validated,
        );

        return response()->json([
            'data' => [
                'recorded' => true,
                'event_id' => Str::uuid()->toString(),
            ],
        ], 201);
    }

    private function nonceCacheKey(int $userId, string $nonce): string
    {
        return 'attestation_nonce:'.$userId.':'.hash('sha256', $nonce);
    }
}
