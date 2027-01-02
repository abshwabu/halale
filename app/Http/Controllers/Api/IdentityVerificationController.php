<?php

namespace App\Http\Controllers\Api;

use App\Enums\MaritalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\RequestPhoneOtpRequest;
use App\Http\Requests\Identity\SubmitLivenessSelfieRequest;
use App\Http\Requests\Identity\UpdateMaritalStatusRequest;
use App\Http\Requests\Identity\VerifyNationalIdRequest;
use App\Http\Requests\Identity\VerifyPhoneOtpRequest;
use App\Http\Resources\IdentityVerificationResource;
use App\Models\User;
use App\Services\Identity\IdentityVerificationService;
use App\Services\Identity\PhoneOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class IdentityVerificationController extends Controller
{
    public function __construct(
        private readonly PhoneOtpService $phoneOtpService,
        private readonly IdentityVerificationService $verificationService,
    ) {}

    public function status(Request $request): IdentityVerificationResource
    {
        /** @var User $user */
        $user = $request->user();
        $verification = $this->verificationService->getOrCreateForUser($user)->load('user');

        return new IdentityVerificationResource($verification);
    }

    public function requestPhoneOtp(RequestPhoneOtpRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $otp = $this->phoneOtpService->requestOtp($user, $request->string('phone')->toString());

        return response()->json([
            'message' => 'OTP sent successfully.',
            'expires_at' => $otp->expires_at->toIso8601String(),
        ], 202);
    }

    public function verifyPhoneOtp(VerifyPhoneOtpRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updatedUser = $this->phoneOtpService->verifyOtp(
            user: $user,
            phone: $request->string('phone')->toString(),
            code: $request->string('code')->toString(),
        );

        return response()->json([
            'message' => 'Phone number verified.',
            'phone_verified_at' => $updatedUser->phone_verified_at?->toIso8601String(),
        ]);
    }

    public function verifyNationalId(VerifyNationalIdRequest $request): IdentityVerificationResource
    {
        /** @var User $user */
        $user = $request->user();

        $verification = $this->verificationService->verifyNationalId(
            user: $user,
            nationalIdNumber: $request->string('national_id_number')->toString(),
            context: array_filter([
                'provider_otp' => $request->filled('provider_otp') ? $request->string('provider_otp')->toString() : null,
                'document_type' => $request->filled('document_type') ? $request->string('document_type')->toString() : null,
                'full_name' => $request->filled('full_name') ? $request->string('full_name')->toString() : null,
                'date_of_birth' => $request->filled('date_of_birth') ? $request->string('date_of_birth')->toString() : null,
                'gender' => $request->filled('gender') ? $request->string('gender')->toString() : null,
            ]),
            documentFront: $request->file('document_front'),
            documentBack: $request->file('document_back'),
        )->load('user');

        return new IdentityVerificationResource($verification);
    }

    public function submitLivenessSelfie(SubmitLivenessSelfieRequest $request): IdentityVerificationResource
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $selfie */
        $selfie = $request->file('selfie');

        $verification = $this->verificationService->submitLivenessSelfie(
            user: $user,
            selfie: $selfie,
            challengeToken: $request->string('challenge_token')->toString(),
        )->load('user');

        return new IdentityVerificationResource($verification);
    }

    public function updateMaritalStatus(UpdateMaritalStatusRequest $request): IdentityVerificationResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var list<array<string, mixed>>|null $details */
        $details = $request->input('existing_marriages_details');

        $verification = $this->verificationService->updateMaritalStatus(
            user: $user,
            maritalStatus: MaritalStatus::from($request->string('marital_status')->toString()),
            existingMarriagesCount: $request->integer('existing_marriages_count'),
            existingMarriagesDetails: is_array($details) ? array_values($details) : null,
        )->load('user');

        return new IdentityVerificationResource($verification);
    }

    public function submitForReview(Request $request): IdentityVerificationResource
    {
        /** @var User $user */
        $user = $request->user();

        $verification = $this->verificationService->submitForReview($user)->load('user');

        return new IdentityVerificationResource($verification);
    }
}
