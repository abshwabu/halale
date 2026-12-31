<?php

namespace App\Http\Controllers\Api;

use App\Enums\Gender;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\SeekerProfileResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SeekerBrowseController extends Controller
{
    /**
     * Structured opposite-gender matchmaking directory (no swiping).
     * Photos are never included here; they remain hidden until released per proposal.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('browse-seekers');

        /** @var User $viewer */
        $viewer = $request->user();
        $targetGender = $this->oppositeGenderFor($viewer);

        if ($targetGender === null) {
            abort(422, 'Your gender must be verified before browsing profiles.');
        }

        $query = User::query()
            ->with(['identityVerification', 'profile'])
            ->withCount('photos')
            ->where('role', UserRole::Seeker->value)
            ->where('gender', $targetGender->value)
            ->whereNotNull('identity_verified_at')
            ->where('id', '!=', $viewer->id)
            ->latest('id');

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

        return SeekerProfileResource::collection($query->paginate(20));
    }

    /**
     * View a single opposite-gender verified seeker profile (photos still hidden by default).
     */
    public function show(Request $request, User $seeker): SeekerProfileResource
    {
        Gate::authorize('browse-seekers');

        /** @var User $viewer */
        $viewer = $request->user();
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

        $seeker->load(['identityVerification', 'profile'])->loadCount('photos');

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
