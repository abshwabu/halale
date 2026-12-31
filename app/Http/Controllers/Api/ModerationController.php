<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReportCategory;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\SeekerPhoto;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Moderation\ModerationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ModerationController extends Controller
{
    public function __construct(
        private readonly ModerationService $moderationService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function fileReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reported_user_id' => ['required', 'integer', 'exists:users,id'],
            'proposal_id' => ['nullable', 'integer', 'exists:proposals,id'],
            'category' => ['required', 'string', Rule::in(ReportCategory::values())],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        /** @var User $reporter */
        $reporter = $request->user();
        /** @var User $reported */
        $reported = User::query()->findOrFail((int) $validated['reported_user_id']);
        $proposal = isset($validated['proposal_id'])
            ? Proposal::query()->find((int) $validated['proposal_id'])
            : null;

        $report = $this->moderationService->fileReport(
            reporter: $reporter,
            reportedUser: $reported,
            category: ReportCategory::from((string) $validated['category']),
            description: (string) $validated['description'],
            proposal: $proposal,
        );

        return response()->json([
            'data' => [
                'id' => $report->id,
                'reported_user_id' => $report->reported_user_id,
                'category' => $report->category->value,
                'status' => $report->status->value,
            ],
        ], 201);
    }

    public function suspendUser(Request $request, User $user): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();

        if (! $staff->isModerator() && ! $staff->isAdmin()) {
            abort(403, 'Only moderators and admins may suspend users.');
        }

        $validated = $request->validate([
            'suspended_until' => ['required', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $updated = $this->moderationService->suspendUser(
            target: $user,
            staff: $staff,
            until: CarbonImmutable::parse((string) $validated['suspended_until']),
            reason: (string) $validated['reason'],
        );

        return response()->json([
            'data' => [
                'user_id' => $updated->id,
                'suspended_until' => $updated->suspended_until?->toIso8601String(),
                'suspension_reason' => $updated->suspension_reason,
            ],
        ]);
    }

    public function banUser(Request $request, User $user): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();

        if (! $staff->isModerator() && ! $staff->isAdmin()) {
            abort(403, 'Only moderators and admins may permanently ban users.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $ban = $this->moderationService->permanentlyBan(
            target: $user,
            staff: $staff,
            reason: (string) $validated['reason'],
        );

        return response()->json([
            'data' => [
                'ban_id' => $ban->id,
                'user_id' => $ban->user_id,
                'banned_by_national_id' => $ban->national_id_hash !== null,
                'banned_by_device' => $ban->device_fingerprint !== null,
                'reason' => $ban->reason,
                'banned_at' => $ban->banned_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Staff-only photo inspection endpoint; logs every staff photo view in audit_logs.
     */
    public function viewPhotoAsStaff(Request $request, SeekerPhoto $photo): Response
    {
        /** @var User $staff */
        $staff = $request->user();

        if (! $staff->isModerator() && ! $staff->isAdmin()) {
            abort(403, 'Only moderators and admins may inspect photos for moderation.');
        }

        $raw = Storage::disk($photo->storage_disk)->get($photo->original_path);
        if ($raw === null) {
            abort(404, 'Photo file not found.');
        }

        $this->auditLogger->record(
            action: 'moderation.viewed_photo',
            auditable: $photo,
            actor: $staff,
            metadata: [
                'owner_id' => $photo->user_id,
                'staff_role' => $staff->role?->value,
            ],
        );

        return response($raw, 200, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
