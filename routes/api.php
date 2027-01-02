<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatModerationController;
use App\Http\Controllers\Api\IdentityModerationController;
use App\Http\Controllers\Api\IdentityVerificationController;
use App\Http\Controllers\Api\MatchingController;
use App\Http\Controllers\Api\MobileSecurityController;
use App\Http\Controllers\Api\ModerationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProposalController;
use App\Http\Controllers\Api\ProposalPhotoController;
use App\Http\Controllers\Api\SeekerBrowseController;
use App\Http\Controllers\Api\SupervisedChatController;
use App\Http\Controllers\Api\WaliController;
use App\Http\Controllers\Api\WaliModerationController;
use App\Http\Middleware\EnsureUserNotSuspendedOrBanned;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', EnsureUserNotSuspendedOrBanned::class])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Authoritative server-side permissions & mobile device security (Play Integrity / App Attest / iOS capture)
    Route::get('/me/capabilities', [MobileSecurityController::class, 'capabilities']);
    Route::prefix('security')->group(function (): void {
        Route::post('/attestation/challenge', [MobileSecurityController::class, 'issueAttestationChallenge']);
        Route::post('/attestation/verify', [MobileSecurityController::class, 'verifyAttestation']);
        Route::post('/screen-capture-event', [MobileSecurityController::class, 'reportScreenCaptureEvent']);
    });

    // Self-service identity verification onboarding
    Route::prefix('identity')->group(function (): void {
        Route::get('/status', [IdentityVerificationController::class, 'status']);
        Route::post('/phone/request-otp', [IdentityVerificationController::class, 'requestPhoneOtp']);
        Route::post('/phone/verify-otp', [IdentityVerificationController::class, 'verifyPhoneOtp']);
        Route::post('/national-id', [IdentityVerificationController::class, 'verifyNationalId']);
        Route::post('/liveness-selfie', [IdentityVerificationController::class, 'submitLivenessSelfie']);
        Route::post('/marital-status', [IdentityVerificationController::class, 'updateMaritalStatus']);
        Route::post('/submit-for-review', [IdentityVerificationController::class, 'submitForReview']);
    });

    // Wali linking, approved-imam requests, and independent wali verification
    Route::prefix('wali')->group(function (): void {
        Route::post('/link', [WaliController::class, 'linkWali']);
        Route::post('/imam-request', [WaliController::class, 'requestImam']);

        Route::prefix('verification')->group(function (): void {
            Route::get('/status', [WaliController::class, 'verificationStatus']);
            Route::post('/national-id', [WaliController::class, 'verifyNationalId']);
            Route::post('/device', [WaliController::class, 'registerDevice']);
            Route::post('/submit-for-review', [WaliController::class, 'submitForReview']);
        });
    });

    // Restricted moderator/admin identity, wali, imam, and compliance review endpoints
    Route::prefix('moderation')->group(function (): void {
        Route::prefix('identity-verifications')->group(function (): void {
            Route::get('/', [IdentityModerationController::class, 'index']);
            Route::get('/{verification}', [IdentityModerationController::class, 'show']);
            Route::get('/{verification}/document/{side}', [IdentityModerationController::class, 'viewDocument'])
                ->whereIn('side', ['front', 'back', 'selfie']);
            Route::post('/{verification}/approve', [IdentityModerationController::class, 'approve']);
            Route::post('/{verification}/reject', [IdentityModerationController::class, 'reject']);
        });

        Route::prefix('wali-verifications')->group(function (): void {
            Route::post('/{waliVerification}/video-call', [WaliModerationController::class, 'recordVideoCall']);
            Route::post('/{waliVerification}/approve', [WaliModerationController::class, 'approveWali']);
            Route::post('/{waliVerification}/reject', [WaliModerationController::class, 'rejectWali']);
        });

        Route::prefix('imam-requests')->group(function (): void {
            Route::post('/{imamRequest}/approve', [WaliModerationController::class, 'approveImamRequest']);
            Route::post('/{imamRequest}/reject', [WaliModerationController::class, 'rejectImamRequest']);
        });

        Route::get('/compliance-flags', [WaliModerationController::class, 'listComplianceFlags']);

        Route::prefix('chat-messages')->group(function (): void {
            Route::get('/held', [ChatModerationController::class, 'listHeld']);
            Route::post('/{message}/approve', [ChatModerationController::class, 'approve']);
            Route::post('/{message}/reject', [ChatModerationController::class, 'reject']);
        });

        Route::post('/users/{user}/suspend', [ModerationController::class, 'suspendUser']);
        Route::post('/users/{user}/ban', [ModerationController::class, 'banUser']);
        Route::get('/photos/{photo}', [ModerationController::class, 'viewPhotoAsStaff']);
    });

    // User safety reports
    Route::post('/reports', [ModerationController::class, 'fileReport']);

    // Seeker profile, matching preferences ("what I am" & "what I want"), & private photo management
    Route::get('/matching/me', [MatchingController::class, 'show']);
    Route::put('/matching/me', [MatchingController::class, 'update']);
    Route::put('/profile', [ProfileController::class, 'updateProfile']);
    Route::post('/profile/photos', [ProfileController::class, 'uploadPhoto']);
    Route::delete('/profile/photos/{photo}', [ProfileController::class, 'deletePhoto']);

    // Verified-only opposite-gender seeker browsing (no swiping, photos hidden by default)
    Route::get('/seekers', [SeekerBrowseController::class, 'index']);
    Route::get('/seekers/{seeker}', [SeekerBrowseController::class, 'show']);

    Route::prefix('proposals')->group(function (): void {
        Route::get('/', [ProposalController::class, 'index']);
        Route::post('/', [ProposalController::class, 'store']);
        Route::get('/{proposal}', [ProposalController::class, 'show']);

        // Server-side state machine actions (no direct state PATCH/PUT endpoint exists).
        Route::post('/{proposal}/submit-to-wali', [ProposalController::class, 'submitToWali']);
        Route::post('/{proposal}/wali-approve', [ProposalController::class, 'approveWali']);
        Route::post('/{proposal}/family-meeting', [ProposalController::class, 'advanceToFamilyMeeting']);
        Route::post('/{proposal}/engage', [ProposalController::class, 'confirmEngagement']);
        Route::post('/{proposal}/close', [ProposalController::class, 'close']);

        // Proposal-scoped photo release & short-lived signed watermarked streaming
        Route::post('/{proposal}/photos/approve-seeker', [ProposalPhotoController::class, 'approveBySeeker']);
        Route::post('/{proposal}/photos/approve-wali', [ProposalPhotoController::class, 'approveByWali']);
        Route::get('/{proposal}/photos/{owner}', [ProposalPhotoController::class, 'index']);
        Route::get('/{proposal}/photos/{photo}/stream/{viewer}', [ProposalPhotoController::class, 'stream'])
            ->middleware('signed')
            ->name('api.photos.stream');

        // Text-only supervised group chat (requester + recipient + wali; no media/deletion/disappearing)
        Route::prefix('/{proposal}/chat')->group(function (): void {
            Route::get('/', [SupervisedChatController::class, 'show']);
            Route::post('/join', [SupervisedChatController::class, 'joinAsWali']);
            Route::get('/messages', [SupervisedChatController::class, 'listMessages']);
            Route::post('/messages', [SupervisedChatController::class, 'sendMessage']);
        });
    });

    Route::prefix('audit-logs')->group(function (): void {
        Route::get('/', [AuditLogController::class, 'index']);
        Route::get('/{auditLog}', [AuditLogController::class, 'show']);
    });
});
