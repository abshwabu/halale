<?php

namespace App\Http\Controllers\Api;

use App\Enums\Gender;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\SeekerProfileResource;
use App\Models\User;
use App\Services\Matching\CompatibilityCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SeekerBrowseController extends Controller
{
    public function __construct(
        private readonly CompatibilityCalculator $compatibilityCalculator,
    ) {}

    /**
     * Structured opposite-gender matchmaking directory ranked by mutual compatibility.
     * Photos are never included here; they remain hidden until released per proposal.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('browse-seekers');

        /** @var User $viewer */
        $viewer = $request->user();
        $viewer->load(['profile', 'preference', 'identityVerification']);
        $targetGender = $this->oppositeGenderFor($viewer);

        if ($targetGender === null) {
            abort(422, 'Your gender must be verified before browsing profiles.');
        }

        $query = User::query()
            ->with(['identityVerification', 'profile', 'preference'])
            ->withCount('photos')
            ->where('role', UserRole::Seeker->value)
            ->where('gender', $targetGender->value)
            ->whereNotNull('identity_verified_at')
            ->where('id', '!=', $viewer->id);

        if ($request->filled('city')) {
            $city = $request->string('city')->toString();
            $query->whereHas('profile', static function (Builder $q) use ($city): void {
                $q->where('city', $city);
            });
        }

        if ($request->filled('marital_status')) {
            $maritalStatus = $request->string('marital_status')->toString();
            $query->whereHas('identityVerification', static function (Builder $q) use ($maritalStatus): void {
                $q->where('marital_status', $maritalStatus);
            });
        }

        $candidates = $query->get();

        // Filter to mutually compatible seekers and sort by highest compatibility score first.
        $compatible = $candidates
            ->map(function (User $candidate) use ($viewer): ?User {
                $result = $this->compatibilityCalculator->evaluate($viewer, $candidate);

                if (! $result->compatible) {
                    return null;
                }

                $candidate->setAttribute('compatibility_score', $result->score);
                $candidate->setAttribute('compatibility_reasons', $result->matchedReasons);

                return $candidate;
            })
            ->filter()
            ->sortByDesc(static fn (User $u): int => (int) $u->getAttribute('compatibility_score'))
            ->values();

        return response()->json([
            'data' => SeekerProfileResource::collection($compatible)->resolve($request),
            'meta' => [
                'matching_setup_complete' => $viewer->hasCompletedMatchingSetup(),
                'total_compatible' => $compatible->count(),
            ],
        ]);
    }

    /**
     * View a single opposite-gender verified seeker profile (photos still hidden by default).
     */
    public function show(Request $request, User $seeker): SeekerProfileResource
    {
        Gate::authorize('browse-seekers');

        /** @var User $viewer */
        $viewer = $request->user();
        $viewer->load(['profile', 'preference', 'identityVerification']);
        $targetGender = $this->oppositeGenderFor($viewer);

        if (
            $targetGender === null
            || ! $seeker->isSeeker()
            || ! $seeker->isIdentityVerified()
            || $seeker->id === $viewer->id
            || $seeker->gender !== $targetGender
        ) {
            abort(403, 'You may only view verified opposite-gender seeker profiles.');
        }

        $seeker->load(['identityVerification', 'profile', 'preference'])->loadCount('photos');
        $result = $this->compatibilityCalculator->evaluate($viewer, $seeker);
        $seeker->setAttribute('compatibility_score', $result->score);
        $seeker->setAttribute('compatibility_reasons', $result->matchedReasons);

        return new SeekerProfileResource($seeker);
    }

    private function oppositeGenderFor(User $viewer): ?Gender
    {
        if ($viewer->isMale()) {
            return Gender::Female;
        }

        if ($viewer->isFemale()) {
            return Gender::Male;
        }

        return null;
    }
}
