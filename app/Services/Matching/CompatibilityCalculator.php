<?php

namespace App\Services\Matching;

use App\Domain\Matching\CompatibilityResult;
use App\Models\SeekerPreference;
use App\Models\SeekerProfile;
use App\Models\User;

class CompatibilityCalculator
{
    /**
     * Ordered prayer observance levels (higher = stricter).
     *
     * @var array<string, int>
     */
    private const array PRAYER_RANK = [
        'improving' => 1,
        'mostly' => 2,
        'five_daily' => 3,
    ];

    /**
     * Calculates mutual compatibility between two verified opposite-gender seekers.
     * Evaluates both directions (A's preferences against B, and B's preferences against A).
     */
    public function evaluate(User $seekerA, User $seekerB): CompatibilityResult
    {
        $seekerA->loadMissing(['profile', 'preference', 'identityVerification']);
        $seekerB->loadMissing(['profile', 'preference', 'identityVerification']);

        $aToB = $this->scoreDirectional($seekerA, $seekerB);
        $bToA = $this->scoreDirectional($seekerB, $seekerA);

        $dealbreakers = array_values(array_unique(array_merge($aToB['dealbreakers'], $bToA['dealbreakers'])));
        $reasons = array_values(array_unique(array_merge($aToB['reasons'], $bToA['reasons'])));

        if ($dealbreakers !== []) {
            return new CompatibilityResult(
                score: 0,
                compatible: false,
                matchedReasons: [],
                dealbreakers: $dealbreakers,
            );
        }

        $mutualScore = (int) round(($aToB['score'] + $bToA['score']) / 2);

        $minThresholdA = $seekerA->preference?->min_compatibility_score ?? 60;
        $minThresholdB = $seekerB->preference?->min_compatibility_score ?? 60;
        $requiredScore = max($minThresholdA, $minThresholdB);

        return new CompatibilityResult(
            score: $mutualScore,
            compatible: $mutualScore >= $requiredScore,
            matchedReasons: $reasons,
            dealbreakers: [],
        );
    }

    /**
     * Evaluates how well $candidate satisfies $viewer's preferences (0..100).
     *
     * @return array{score: int, reasons: list<string>, dealbreakers: list<string>}
     */
    private function scoreDirectional(User $viewer, User $candidate): array
    {
        /** @var SeekerPreference|null $pref */
        $pref = $viewer->preference;
        /** @var SeekerProfile|null $candProfile */
        $candProfile = $candidate->profile;
        /** @var SeekerProfile|null $viewerProfile */
        $viewerProfile = $viewer->profile;

        $score = 0;
        $reasons = [];
        $dealbreakers = [];

        // 1. Deen / Prayer level (25 pts — hard dealbreaker if below viewer's minimum)
        $candPrayer = $candProfile?->prayer_level;
        $minPrayer = $pref?->min_prayer_level;
        if ($minPrayer !== null && $candPrayer !== null) {
            $candRank = self::PRAYER_RANK[$candPrayer] ?? 0;
            $minRank = self::PRAYER_RANK[$minPrayer] ?? 0;
            if ($candRank < $minRank) {
                $dealbreakers[] = 'prayer_level_below_minimum';
            } else {
                $score += 25;
                $reasons[] = 'Prayer observance aligned';
            }
        } else {
            $score += 20;
        }

        // 2. Age range (15 pts — hard dealbreaker if outside [min_age, max_age])
        $candAge = $this->resolveAge($candidate);
        if ($pref !== null && $candAge !== null) {
            if ($candAge < $pref->min_age || $candAge > $pref->max_age) {
                $dealbreakers[] = 'age_outside_preferred_range';
            } else {
                $score += 15;
                $reasons[] = 'Within preferred age range';
            }
        } else {
            $score += 12;
        }

        // 3. Marital status & existing marriages (15 pts — hard dealbreaker on unaccepted existing marriages)
        $candExistingMarriages = $candidate->identityVerification?->existing_marriages_count ?? 0;
        $candMarital = $candidate->identityVerification?->marital_status?->value;
        if ($pref !== null && $candExistingMarriages > 0 && ! $pref->accepts_existing_marriages) {
            $dealbreakers[] = 'existing_marriages_not_accepted';
        } else {
            $preferredStatuses = $pref?->preferred_marital_statuses ?? [];
            if ($preferredStatuses === [] || ($candMarital !== null && in_array($candMarital, $preferredStatuses, true))) {
                $score += 15;
            } else {
                $score += 5;
            }
        }

        // 4. Marriage timeline (15 pts)
        $candTimeline = $candProfile?->marriage_timeline;
        $prefTimelines = $pref?->preferred_timelines ?? [];
        if ($prefTimelines !== [] && $candTimeline !== null && in_array($candTimeline, $prefTimelines, true)) {
            $score += 15;
            $reasons[] = 'Aligned marriage timeline';
        } elseif ($candTimeline !== null && $viewerProfile?->marriage_timeline === $candTimeline) {
            $score += 15;
            $reasons[] = 'Same marriage timeline';
        } elseif ($prefTimelines === []) {
            $score += 12;
        } else {
            $score += 4;
        }

        // 5. Location / Relocation (10 pts)
        $candCity = $candProfile?->city;
        $prefCities = array_map('strtolower', $pref?->preferred_cities ?? []);
        if ($candCity !== null && $prefCities !== [] && in_array(strtolower($candCity), $prefCities, true)) {
            $score += 10;
            $reasons[] = "Preferred city: {$candCity}";
        } elseif ($candCity !== null && $viewerProfile?->city !== null && strcasecmp($candCity, $viewerProfile->city) === 0) {
            $score += 10;
            $reasons[] = "Same city: {$candCity}";
        } elseif ($candProfile?->willing_to_relocate === 'yes' || $viewerProfile?->willing_to_relocate === 'yes' || $prefCities === []) {
            $score += 7;
        } else {
            $score += 2;
        }

        // 6. Children alignment (10 pts — hard dealbreaker on strict yes vs no conflict)
        $viewerWantsChildren = $pref?->wants_children ?? $viewerProfile?->wants_children ?? 'open';
        $candWantsChildren = $candProfile?->wants_children ?? 'open';
        if (
            ($viewerWantsChildren === 'yes' && $candWantsChildren === 'no')
            || ($viewerWantsChildren === 'no' && $candWantsChildren === 'yes')
        ) {
            $dealbreakers[] = 'children_preference_conflict';
        } else {
            $score += 10;
            if ($viewerWantsChildren === $candWantsChildren && $viewerWantsChildren !== 'open') {
                $reasons[] = 'Family & children goals aligned';
            }
        }

        // 7. Education & Languages (10 pts)
        $eduScore = 5;
        $prefEdu = $pref?->preferred_education_levels ?? [];
        if ($prefEdu !== [] && $candProfile?->education_level !== null && ! in_array($candProfile->education_level, $prefEdu, true)) {
            $eduScore = 2;
        }

        $langScore = 5;
        $candLangs = array_map('strtolower', $candProfile?->languages ?? []);
        $prefLangs = array_map('strtolower', $pref?->preferred_languages ?? []);
        $viewerLangs = array_map('strtolower', $viewerProfile?->languages ?? []);

        $shared = array_values(array_intersect($candLangs, $prefLangs !== [] ? $prefLangs : $viewerLangs));
        if ($shared !== []) {
            $reasons[] = 'Shared language: '.ucfirst($shared[0]);
        } elseif ($prefLangs !== []) {
            $langScore = 1;
        }

        $score += $eduScore + $langScore;

        return [
            'score' => min(100, max(0, $score)),
            'reasons' => $reasons,
            'dealbreakers' => $dealbreakers,
        ];
    }

    private function resolveAge(User $user): ?int
    {
        if ($user->identityVerification?->verified_age_years !== null) {
            return $user->identityVerification->verified_age_years;
        }

        if ($user->profile?->birth_year !== null) {
            return max(18, (int) now()->year - $user->profile->birth_year);
        }

        return null;
    }
}
