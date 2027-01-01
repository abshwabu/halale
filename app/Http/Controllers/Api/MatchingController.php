<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matching\SaveMatchingSetupRequest;
use App\Models\SeekerPreference;
use App\Models\SeekerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MatchingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isSeeker()) {
            abort(403, 'Only seekers have matching profiles and preferences.');
        }

        $user->load(['profile', 'preference']);

        return response()->json([
            'data' => $this->formatSetup($user),
        ]);
    }

    public function update(SaveMatchingSetupRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isSeeker()) {
            abort(403, 'Only seekers have matching profiles and preferences.');
        }

        $aboutMe = $request->validated('about_me');
        $lookingFor = $request->validated('looking_for');

        DB::transaction(function () use ($user, $aboutMe, $lookingFor): void {
            SeekerProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'city' => $aboutMe['city'],
                    'country' => $aboutMe['country'] ?? 'Ethiopia',
                    'birth_year' => $aboutMe['birth_year'] ?? null,
                    'education_level' => $aboutMe['education_level'],
                    'education' => $aboutMe['education'] ?? null,
                    'occupation' => $aboutMe['occupation'] ?? null,
                    'prayer_level' => $aboutMe['prayer_level'],
                    'wants_children' => $aboutMe['wants_children'],
                    'willing_to_relocate' => $aboutMe['willing_to_relocate'],
                    'marriage_timeline' => $aboutMe['marriage_timeline'],
                    'languages' => array_values($aboutMe['languages'] ?? []),
                    'bio' => $aboutMe['bio'] ?? null,
                    'profile_completed_at' => now(),
                ],
            );

            SeekerPreference::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'min_age' => (int) $lookingFor['min_age'],
                    'max_age' => (int) $lookingFor['max_age'],
                    'preferred_cities' => array_values($lookingFor['preferred_cities'] ?? []),
                    'preferred_marital_statuses' => array_values($lookingFor['preferred_marital_statuses'] ?? []),
                    'accepts_existing_marriages' => (bool) $lookingFor['accepts_existing_marriages'],
                    'min_prayer_level' => $lookingFor['min_prayer_level'] ?? null,
                    'preferred_education_levels' => array_values($lookingFor['preferred_education_levels'] ?? []),
                    'wants_children' => $lookingFor['wants_children'],
                    'preferred_timelines' => array_values($lookingFor['preferred_timelines'] ?? []),
                    'preferred_languages' => array_values($lookingFor['preferred_languages'] ?? []),
                    'min_compatibility_score' => (int) ($lookingFor['min_compatibility_score'] ?? 60),
                    'preferences_completed_at' => now(),
                ],
            );
        });

        $user->load(['profile', 'preference']);

        return response()->json([
            'data' => $this->formatSetup($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSetup(User $user): array
    {
        $profile = $user->profile;
        $pref = $user->preference;

        return [
            'is_complete' => $user->hasCompletedMatchingSetup(),
            'about_me' => [
                'city' => $profile?->city,
                'country' => $profile?->country ?? 'Ethiopia',
                'birth_year' => $profile?->birth_year,
                'education_level' => $profile?->education_level ?? 'bachelors',
                'education' => $profile?->education,
                'occupation' => $profile?->occupation,
                'prayer_level' => $profile?->prayer_level ?? 'five_daily',
                'wants_children' => $profile?->wants_children ?? 'yes',
                'willing_to_relocate' => $profile?->willing_to_relocate ?? 'open',
                'marriage_timeline' => $profile?->marriage_timeline ?? 'within_1_year',
                'languages' => $profile?->languages ?? ['amharic', 'english'],
                'bio' => $profile?->bio,
            ],
            'looking_for' => [
                'min_age' => $pref?->min_age ?? 20,
                'max_age' => $pref?->max_age ?? 40,
                'preferred_cities' => $pref?->preferred_cities ?? [],
                'preferred_marital_statuses' => $pref?->preferred_marital_statuses ?? [],
                'accepts_existing_marriages' => $pref?->accepts_existing_marriages ?? false,
                'min_prayer_level' => $pref?->min_prayer_level ?? 'five_daily',
                'preferred_education_levels' => $pref?->preferred_education_levels ?? [],
                'wants_children' => $pref?->wants_children ?? 'open',
                'preferred_timelines' => $pref?->preferred_timelines ?? [],
                'preferred_languages' => $pref?->preferred_languages ?? [],
                'min_compatibility_score' => $pref?->min_compatibility_score ?? 60,
            ],
        ];
    }
}
