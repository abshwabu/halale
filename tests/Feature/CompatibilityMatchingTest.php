<?php

namespace Tests\Feature;

use App\Enums\MaritalStatus;
use App\Models\IdentityVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompatibilityMatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_seekers_can_save_about_me_and_looking_for_and_browse_only_mutually_compatible_matches(): void
    {
        $wali = User::factory()->wali()->create();
        $male = User::factory()->maleSeeker()->create();
        $compatibleFemale = User::factory()->seeker($wali)->create();
        $incompatiblePrayerFemale = User::factory()->seeker($wali)->create();
        $incompatibleAgeFemale = User::factory()->seeker($wali)->create();

        // Give each user verified ages
        IdentityVerification::query()->create([
            'user_id' => $male->id,
            'verified_age_years' => 29,
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
        ]);
        IdentityVerification::query()->create([
            'user_id' => $compatibleFemale->id,
            'verified_age_years' => 26,
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
        ]);
        IdentityVerification::query()->create([
            'user_id' => $incompatiblePrayerFemale->id,
            'verified_age_years' => 25,
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
        ]);
        IdentityVerification::query()->create([
            'user_id' => $incompatibleAgeFemale->id,
            'verified_age_years' => 45,
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
        ]);

        // 1. Male saves "What I am" + "What I want"
        Sanctum::actingAs($male);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'bachelors',
                'prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
                'languages' => ['amharic', 'english'],
            ],
            'looking_for' => [
                'min_age' => 22,
                'max_age' => 32,
                'preferred_cities' => ['Addis Ababa'],
                'accepts_existing_marriages' => false,
                'min_prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'preferred_timelines' => ['within_6_months'],
                'min_compatibility_score' => 70,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.is_complete', true);

        // 2. Compatible female matches all criteria mutually
        Sanctum::actingAs($compatibleFemale);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'masters',
                'prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
                'languages' => ['amharic', 'english'],
            ],
            'looking_for' => [
                'min_age' => 25,
                'max_age' => 35,
                'preferred_cities' => ['Addis Ababa'],
                'accepts_existing_marriages' => false,
                'min_prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'preferred_timelines' => ['within_6_months'],
                'min_compatibility_score' => 70,
            ],
        ])->assertOk();

        // 3. Incompatible female (prayer level below male's five_daily minimum)
        Sanctum::actingAs($incompatiblePrayerFemale);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'bachelors',
                'prayer_level' => 'improving',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
            ],
            'looking_for' => [
                'min_age' => 22,
                'max_age' => 35,
                'accepts_existing_marriages' => false,
                'wants_children' => 'yes',
            ],
        ])->assertOk();

        // 4. Incompatible female (age 45 outside male's 22-32 range)
        Sanctum::actingAs($incompatibleAgeFemale);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'masters',
                'prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
            ],
            'looking_for' => [
                'min_age' => 25,
                'max_age' => 50,
                'accepts_existing_marriages' => false,
                'wants_children' => 'yes',
            ],
        ])->assertOk();

        // Browse as male -> ONLY compatibleFemale is returned, with high score & matched reasons!
        Sanctum::actingAs($male);
        $response = $this->getJson('/api/seekers')->assertOk();

        $response->assertJsonPath('meta.matching_setup_complete', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $compatibleFemale->id);

        $score = $response->json('data.0.compatibility.score');
        $this->assertGreaterThanOrEqual(90, $score);
        $this->assertNotEmpty($response->json('data.0.compatibility.reasons'));
    }

    public function test_existing_marriage_dealbreaker_is_enforced_mutually(): void
    {
        $wali = User::factory()->wali()->create();
        $marriedMale = User::factory()->maleSeeker()->create();
        $femaleNotAccepting = User::factory()->seeker($wali)->create();
        $femaleAccepting = User::factory()->seeker($wali)->create();

        IdentityVerification::query()->create([
            'user_id' => $marriedMale->id,
            'verified_age_years' => 34,
            'marital_status' => MaritalStatus::Married,
            'existing_marriages_count' => 1,
        ]);

        Sanctum::actingAs($marriedMale);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'bachelors',
                'prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
            ],
            'looking_for' => [
                'min_age' => 22,
                'max_age' => 40,
                'accepts_existing_marriages' => false,
                'wants_children' => 'yes',
            ],
        ])->assertOk();

        Sanctum::actingAs($femaleNotAccepting);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'bachelors',
                'prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
            ],
            'looking_for' => [
                'min_age' => 25,
                'max_age' => 40,
                'accepts_existing_marriages' => false,
                'wants_children' => 'yes',
            ],
        ])->assertOk();

        Sanctum::actingAs($femaleAccepting);
        $this->putJson('/api/matching/me', [
            'about_me' => [
                'city' => 'Addis Ababa',
                'education_level' => 'bachelors',
                'prayer_level' => 'five_daily',
                'wants_children' => 'yes',
                'willing_to_relocate' => 'open',
                'marriage_timeline' => 'within_6_months',
            ],
            'looking_for' => [
                'min_age' => 25,
                'max_age' => 40,
                'accepts_existing_marriages' => true,
                'wants_children' => 'yes',
            ],
        ])->assertOk();

        // Married male sees ONLY femaleAccepting, never femaleNotAccepting!
        Sanctum::actingAs($marriedMale);
        $this->getJson('/api/seekers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $femaleAccepting->id);
    }
}
