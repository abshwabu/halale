<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\ApproveIdentityVerificationRequest;
use App\Http\Requests\Identity\RejectIdentityVerificationRequest;
use App\Http\Requests\Wali\ApproveImamWaliRequest;
use App\Http\Requests\Wali\RecordWaliVideoCallRequest;
use App\Http\Resources\ComplianceFlagResource;
use App\Http\Resources\ImamWaliRequestResource;
use App\Http\Resources\WaliVerificationResource;
use App\Models\ComplianceFlag;
use App\Models\ImamWaliRequest;
use App\Models\User;
use App\Models\WaliVerification;
use App\Services\Wali\ImamWaliRequestService;
use App\Services\Wali\WaliVerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class WaliModerationController extends Controller
{
    public function __construct(
        private readonly WaliVerificationService $waliService,
        private readonly ImamWaliRequestService $imamRequestService,
    ) {}

    public function recordVideoCall(
        RecordWaliVideoCallRequest $request,
        WaliVerification $waliVerification,
    ): WaliVerificationResource {
        Gate::authorize('recordVideoCall', $waliVerification);

        /** @var User $moderator */
        $moderator = $request->user();
        /** @var UploadedFile $recording */
        $recording = $request->file('recording');

        $updated = $this->waliService->recordModeratorVideoCall(
            verification: $waliVerification,
            moderator: $moderator,
            consentGiven: $request->boolean('consent_given'),
            recording: $recording,
            notes: $request->filled('notes') ? $request->string('notes')->toString() : null,
        )->load('user');

        return new WaliVerificationResource($updated);
    }

    public function approveWali(
        ApproveIdentityVerificationRequest $request,
        WaliVerification $waliVerification,
    ): WaliVerificationResource {
        Gate::authorize('approve', $waliVerification);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->waliService->approve(
            verification: $waliVerification,
            moderator: $moderator,
            note: $request->filled('note') ? $request->string('note')->toString() : null,
        )->load('user');

        return new WaliVerificationResource($updated);
    }

    public function rejectWali(
        RejectIdentityVerificationRequest $request,
        WaliVerification $waliVerification,
    ): WaliVerificationResource {
        Gate::authorize('reject', $waliVerification);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->waliService->reject(
            verification: $waliVerification,
            moderator: $moderator,
            reason: $request->string('reason')->toString(),
        )->load('user');

        return new WaliVerificationResource($updated);
    }

    public function approveImamRequest(
        ApproveImamWaliRequest $request,
        ImamWaliRequest $imamRequest,
    ): ImamWaliRequestResource {
        Gate::authorize('approve', $imamRequest);

        /** @var User $moderator */
        $moderator = $request->user();
        /** @var User $imam */
        $imam = User::query()->findOrFail($request->integer('imam_id'));

        $updated = $this->imamRequestService->approve(
            imamRequest: $imamRequest,
            moderator: $moderator,
            imam: $imam,
            decisionNotes: $request->filled('decision_notes') ? $request->string('decision_notes')->toString() : null,
        );

        return new ImamWaliRequestResource($updated);
    }

    public function rejectImamRequest(
        RejectIdentityVerificationRequest $request,
        ImamWaliRequest $imamRequest,
    ): ImamWaliRequestResource {
        Gate::authorize('reject', $imamRequest);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->imamRequestService->reject(
            imamRequest: $imamRequest,
            moderator: $moderator,
            reason: $request->string('reason')->toString(),
        );

        return new ImamWaliRequestResource($updated);
    }

    public function listComplianceFlags(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ComplianceFlag::class);

        $query = ComplianceFlag::query()->latest('id');

        if ($request->filled('flag_type')) {
            $query->where('flag_type', $request->string('flag_type')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        return ComplianceFlagResource::collection($query->paginate(20));
    }
}
