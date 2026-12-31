<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProposalPhotoReleaseResource;
use App\Models\Proposal;
use App\Models\SeekerPhoto;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Photos\PhotoPrivacyService;
use App\Services\Photos\PhotoWatermarkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProposalPhotoController extends Controller
{
    public function __construct(
        private readonly PhotoPrivacyService $photoPrivacyService,
        private readonly PhotoWatermarkService $watermarkService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function approveBySeeker(Request $request, Proposal $proposal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $release = $this->photoPrivacyService->approveBySeeker($proposal, $user)
            ->load(['proposal', 'owner']);

        return (new ProposalPhotoReleaseResource($release))
            ->response()
            ->setStatusCode(200);
    }

    public function approveByWali(Request $request, Proposal $proposal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $release = $this->photoPrivacyService->approveByWali($proposal, $user)
            ->load(['proposal', 'owner']);

        return (new ProposalPhotoReleaseResource($release))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Returns short-lived, per-viewer signed URLs for watermarked photos ONLY when
     * the proposal is active and all required approvals (seeker + wali for women) are granted.
     */
    public function index(Request $request, Proposal $proposal, User $owner): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        if (! $this->photoPrivacyService->canViewPhotos($proposal, $owner, $viewer)) {
            abort(403, 'Photo access is not approved for this proposal.');
        }

        $photos = SeekerPhoto::query()
            ->where('user_id', $owner->id)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $ttl = (int) config('photos.signed_url_ttl_seconds', 120);

        return response()->json([
            'data' => $photos->map(fn (SeekerPhoto $photo): array => [
                'id' => $photo->id,
                'is_primary' => $photo->is_primary,
                'signed_url' => $this->photoPrivacyService->generateSignedPhotoUrl($proposal, $photo, $viewer),
                'expires_in_seconds' => $ttl,
            ])->all(),
        ]);
    }

    /**
     * Streams a dynamically watermarked copy bound to the authenticated viewer.
     * Never sends the raw original; immediately denies access if the proposal closes,
     * if the signed URL expires/is tampered, or if a different user presents the URL.
     */
    public function stream(Request $request, Proposal $proposal, SeekerPhoto $photo, User $viewer): Response
    {
        /** @var User $authenticated */
        $authenticated = $request->user();

        if ($authenticated->id !== $viewer->id) {
            abort(403, 'This signed photo URL is bound to a different viewer.');
        }

        $photo->loadMissing('user');
        $owner = $photo->user;

        if (! $this->photoPrivacyService->canViewPhotos($proposal, $owner, $viewer)) {
            abort(403, 'Photo access has ended or is not approved for this proposal.');
        }

        $rendered = $this->watermarkService->renderForViewer($photo, $proposal, $viewer);

        $this->auditLogger->record(
            action: 'photo.viewed',
            auditable: $photo,
            actor: $viewer,
            metadata: [
                'proposal_id' => $proposal->id,
                'owner_id' => $owner->id,
                'watermark_tag' => $rendered['watermark_tag'],
            ],
        );

        return response($rendered['bytes'], 200, [
            'Content-Type' => $rendered['mime_type'],
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Watermark-Tag' => $rendered['watermark_tag'],
        ]);
    }
}
