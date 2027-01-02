<?php

namespace App\Http\Controllers\Api;

use App\Enums\WaliRelationship;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\VerifyNationalIdRequest;
use App\Http\Requests\Wali\CreateImamWaliRequest;
use App\Http\Requests\Wali\LinkWaliRequest;
use App\Http\Requests\Wali\RegisterWaliDeviceRequest;
use App\Http\Resources\ImamWaliRequestResource;
use App\Http\Resources\WaliLinkResource;
use App\Http\Resources\WaliVerificationResource;
use App\Models\User;
use App\Services\Wali\ImamWaliRequestService;
use App\Services\Wali\WaliVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaliController extends Controller
{
    public function __construct(
        private readonly WaliVerificationService $waliService,
        private readonly ImamWaliRequestService $imamRequestService,
    ) {}

    public function linkWali(LinkWaliRequest $request): JsonResponse
    {
        /** @var User $ward */
        $ward = $request->user();
        /** @var User $wali */
        $wali = User::query()->findOrFail($request->integer('wali_id'));

        $link = $this->waliService->linkWali(
            ward: $ward,
            wali: $wali,
            relationship: WaliRelationship::from($request->string('relationship')->toString()),
            familyGroupCode: $request->filled('family_group_code') ? $request->string('family_group_code')->toString() : null,
            wardDeviceFingerprint: $request->filled('device_fingerprint') ? $request->string('device_fingerprint')->toString() : null,
        );

        return (new WaliLinkResource($link))
            ->response()
            ->setStatusCode(201);
    }

    public function requestImam(CreateImamWaliRequest $request): JsonResponse
    {
        /** @var User $ward */
        $ward = $request->user();

        $imamRequest = $this->imamRequestService->submitRequest(
            ward: $ward,
            reason: $request->string('reason')->toString(),
        );

        return (new ImamWaliRequestResource($imamRequest))
            ->response()
            ->setStatusCode(201);
    }

    public function verificationStatus(Request $request): WaliVerificationResource
    {
        /** @var User $wali */
        $wali = $request->user();
        $verification = $this->waliService->getOrCreateForWali($wali)->load('user');

        return new WaliVerificationResource($verification);
    }

    public function verifyNationalId(VerifyNationalIdRequest $request): JsonResponse
    {
        /** @var User $wali */
        $wali = $request->user();

        $verification = $this->waliService->verifyNationalId(
            wali: $wali,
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

        return (new WaliVerificationResource($verification))
            ->response()
            ->setStatusCode(200);
    }

    public function registerDevice(RegisterWaliDeviceRequest $request): JsonResponse
    {
        /** @var User $wali */
        $wali = $request->user();

        $verification = $this->waliService->registerDevice(
            wali: $wali,
            deviceFingerprint: $request->string('device_fingerprint')->toString(),
        )->load('user');

        return (new WaliVerificationResource($verification))
            ->response()
            ->setStatusCode(200);
    }

    public function submitForReview(Request $request): WaliVerificationResource
    {
        /** @var User $wali */
        $wali = $request->user();

        $verification = $this->waliService->submitForReview($wali)->load('user');

        return new WaliVerificationResource($verification);
    }
}
