<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\ApproveIdentityVerificationRequest;
use App\Http\Requests\Identity\RejectIdentityVerificationRequest;
use App\Http\Resources\IdentityVerificationResource;
use App\Http\Resources\SensitiveIdentityVerificationResource;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\IdentityVerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class IdentityModerationController extends Controller
{
    public function __construct(
        private readonly IdentityVerificationService $verificationService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', IdentityVerification::class);

        $query = IdentityVerification::query()
            ->with('user')
            ->latest('submitted_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        // List endpoint always returns redacted status summaries, never raw decrypted ID PII.
        return IdentityVerificationResource::collection($query->paginate(20));
    }

    public function show(Request $request, IdentityVerification $verification): SensitiveIdentityVerificationResource
    {
        Gate::authorize('viewSensitiveData', $verification);

        /** @var User $actor */
        $actor = $request->user();

        $this->auditLogger->record(
            action: 'identity.sensitive_data_accessed',
            auditable: $verification,
            actor: $actor,
            metadata: ['target_user_id' => $verification->user_id],
        );

        return new SensitiveIdentityVerificationResource($verification->load('user'));
    }

    public function approve(
        ApproveIdentityVerificationRequest $request,
        IdentityVerification $verification,
    ): IdentityVerificationResource {
        Gate::authorize('approve', $verification);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->verificationService->approve(
            verification: $verification,
            moderator: $moderator,
            note: $request->filled('note') ? $request->string('note')->toString() : null,
        )->load('user');

        return new IdentityVerificationResource($updated);
    }

    public function reject(
        RejectIdentityVerificationRequest $request,
        IdentityVerification $verification,
    ): IdentityVerificationResource {
        Gate::authorize('reject', $verification);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->verificationService->reject(
            verification: $verification,
            moderator: $moderator,
            reason: $request->string('reason')->toString(),
        )->load('user');

        return new IdentityVerificationResource($updated);
    }
}
