<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\IdentityVerificationStatus;
use App\Enums\UserRole;
use App\Enums\WaliLinkStatus;
use App\Enums\WaliRelationship;
use App\Models\User;
use App\Models\WaliLink;
use App\Models\WaliVerification;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::Seeker,
            'gender' => null,
            'device_fingerprint' => 'dev-'.Str::random(16),
            'is_approved_imam' => false,
            'wali_id' => null,
            'phone' => null,
            'phone_verified_at' => null,
            'identity_verified_at' => null,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function seeker(?User $wali = null): static
    {
        $factory = $this->state(fn (array $attributes) => [
            'role' => UserRole::Seeker,
            'gender' => $wali !== null ? Gender::Female : Gender::Male,
            'wali_id' => $wali?->id,
            'phone' => '+2519'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'identity_verified_at' => now(),
        ]);

        if ($wali !== null) {
            return $factory->afterCreating(function (User $ward) use ($wali): void {
                $verification = WaliVerification::query()->firstOrCreate(
                    ['user_id' => $wali->id],
                    [
                        'national_id_provider' => 'fayda',
                        'national_id_hash' => hash('sha256', 'factory-wali-'.$wali->id),
                        'verified_age_years' => 45,
                        'national_id_verified_at' => now(),
                        'device_fingerprint' => $wali->device_fingerprint ?? 'wali-dev-'.$wali->id,
                        'device_verified_at' => now(),
                        'video_call_recording_path' => 'wali-video-calls/factory-'.$wali->id.'.mp4',
                        'video_call_recording_hash' => hash('sha256', 'factory-call-'.$wali->id),
                        'video_call_consent_given' => true,
                        'video_call_consent_recorded_at' => now(),
                        'video_call_recorded_at' => now(),
                        'submitted_at' => now(),
                        'reviewed_at' => now(),
                    ],
                );
                if ($verification->status !== IdentityVerificationStatus::Approved) {
                    $verification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();
                }

                WaliLink::query()->firstOrCreate(
                    ['ward_id' => $ward->id, 'wali_id' => $wali->id],
                    [
                        'relationship' => WaliRelationship::Father,
                        'family_group_code' => 'FAM-'.$wali->id,
                        'status' => WaliLinkStatus::Approved,
                        'reviewed_at' => now(),
                    ],
                );
            });
        }

        return $factory;
    }

    public function femaleSeeker(?User $wali = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Seeker,
            'gender' => Gender::Female,
            'wali_id' => $wali?->id,
            'phone' => '+2519'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'identity_verified_at' => now(),
        ]);
    }

    public function maleSeeker(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Seeker,
            'gender' => Gender::Male,
            'wali_id' => null,
            'phone' => '+2519'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'identity_verified_at' => now(),
        ]);
    }

    public function unverifiedIdentity(?User $wali = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Seeker,
            'gender' => $wali !== null ? Gender::Female : Gender::Male,
            'wali_id' => $wali?->id,
            'phone' => null,
            'phone_verified_at' => null,
            'identity_verified_at' => null,
        ]);
    }

    public function wali(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Wali,
            'gender' => Gender::Male,
            'is_approved_imam' => false,
            'wali_id' => null,
        ]);
    }

    public function approvedImam(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Wali,
            'gender' => Gender::Male,
            'is_approved_imam' => true,
            'phone' => '+2519'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'wali_id' => null,
        ])->afterCreating(function (User $imam): void {
            $verification = WaliVerification::query()->create([
                'user_id' => $imam->id,
                'national_id_provider' => 'fayda',
                'national_id_hash' => hash('sha256', 'factory-imam-'.$imam->id),
                'verified_age_years' => 42,
                'national_id_verified_at' => now(),
                'device_fingerprint' => $imam->device_fingerprint ?? 'imam-dev-'.$imam->id,
                'device_verified_at' => now(),
                'video_call_recording_path' => 'wali-video-calls/imam-'.$imam->id.'.mp4',
                'video_call_recording_hash' => hash('sha256', 'imam-call-'.$imam->id),
                'video_call_consent_given' => true,
                'video_call_consent_recorded_at' => now(),
                'video_call_recorded_at' => now(),
                'submitted_at' => now(),
                'reviewed_at' => now(),
            ]);
            $verification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();
        });
    }

    public function moderator(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Moderator,
            'wali_id' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'wali_id' => null,
        ]);
    }
}
