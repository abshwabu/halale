<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\IdentityVerificationStatus;
use App\Enums\MaritalStatus;
use App\Enums\UserRole;
use App\Enums\WaliLinkStatus;
use App\Enums\WaliRelationship;
use App\Models\IdentityVerification;
use App\Models\SeekerPreference;
use App\Models\SeekerProfile;
use App\Models\User;
use App\Models\WaliLink;
use App\Models\WaliVerification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        // 1. Admin & Moderator (with TOTP 2FA secrets for Filament /admin)
        $admin = User::query()->create([
            'name' => 'Platform Admin',
            'email' => 'admin@nikah.test',
            'email_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Admin,
            'device_fingerprint' => 'seed-admin-device',
        ]);
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXQ');

        $moderator = User::query()->create([
            'name' => 'Senior Moderator',
            'email' => 'moderator@nikah.test',
            'email_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Moderator,
            'device_fingerprint' => 'seed-mod-device',
        ]);
        $moderator->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        // 2. Verified Family Wali (Father)
        $wali = User::query()->create([
            'name' => 'Ibrahim Hassan (Wali)',
            'email' => 'ibrahim.wali@nikah.test',
            'email_verified_at' => now(),
            'phone' => '+251911100001',
            'phone_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Wali,
            'gender' => Gender::Male,
            'device_fingerprint' => 'seed-wali-device-001',
        ]);

        $waliVerification = WaliVerification::query()->create([
            'user_id' => $wali->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-WALI-0001'),
            'national_id_number_encrypted' => 'FIN-WALI-0001',
            'verified_full_name_encrypted' => 'Ibrahim Hassan',
            'verified_date_of_birth_encrypted' => '1970-03-10',
            'verified_age_years' => 56,
            'national_id_verified_at' => now(),
            'device_fingerprint' => 'seed-wali-device-001',
            'device_verified_at' => now(),
            'video_call_recording_path' => 'wali-video-calls/seed-wali.mp4',
            'video_call_recording_hash' => hash('sha256', 'seed-wali-call'),
            'video_call_consent_given' => true,
            'video_call_consent_recorded_at' => now(),
            'video_call_recorded_at' => now(),
            'video_call_moderator_id' => $moderator->id,
            'submitted_at' => now(),
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);
        $waliVerification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();

        // 3. Vetted Approved Imam (for women without an eligible family wali)
        $imam = User::query()->create([
            'name' => 'Sheikh Yusuf Ahmed (Approved Imam)',
            'email' => 'imam.yusuf@nikah.test',
            'email_verified_at' => now(),
            'phone' => '+251911100002',
            'phone_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Wali,
            'gender' => Gender::Male,
            'is_approved_imam' => true,
            'device_fingerprint' => 'seed-imam-device-001',
        ]);

        $imamVerification = WaliVerification::query()->create([
            'user_id' => $imam->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-IMAM-0001'),
            'national_id_number_encrypted' => 'FIN-IMAM-0001',
            'verified_full_name_encrypted' => 'Yusuf Ahmed',
            'verified_date_of_birth_encrypted' => '1978-08-20',
            'verified_age_years' => 48,
            'national_id_verified_at' => now(),
            'device_fingerprint' => 'seed-imam-device-001',
            'device_verified_at' => now(),
            'video_call_recording_path' => 'wali-video-calls/seed-imam.mp4',
            'video_call_recording_hash' => hash('sha256', 'seed-imam-call'),
            'video_call_consent_given' => true,
            'video_call_consent_recorded_at' => now(),
            'video_call_recorded_at' => now(),
            'video_call_moderator_id' => $moderator->id,
            'submitted_at' => now(),
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);
        $imamVerification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();

        // 4. Verified Female Seeker (linked to Verified Wali)
        $female = User::query()->create([
            'name' => 'Amina Ibrahim',
            'email' => 'amina@nikah.test',
            'email_verified_at' => now(),
            'phone' => '+251911200001',
            'phone_verified_at' => now(),
            'identity_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Seeker,
            'gender' => Gender::Female,
            'wali_id' => $wali->id,
            'device_fingerprint' => 'seed-female-device-001',
        ]);

        $femaleVerification = IdentityVerification::query()->create([
            'user_id' => $female->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-FEMALE-0001'),
            'national_id_number_encrypted' => 'FIN-FEMALE-0001',
            'verified_full_name_encrypted' => 'Amina Ibrahim Hassan',
            'verified_date_of_birth_encrypted' => '1999-05-14',
            'verified_age_years' => 27,
            'national_id_verified_at' => now(),
            'liveness_selfie_path' => 'identity-selfies/seed-amina.jpg',
            'liveness_selfie_hash' => hash('sha256', 'seed-amina'),
            'liveness_passed' => true,
            'liveness_submitted_at' => now(),
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
            'submitted_at' => now(),
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);
        $femaleVerification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();

        WaliLink::query()->create([
            'ward_id' => $female->id,
            'wali_id' => $wali->id,
            'relationship' => WaliRelationship::Father,
            'family_group_code' => 'FAM-IBRAHIM',
            'status' => WaliLinkStatus::Approved,
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);

        SeekerProfile::query()->create([
            'user_id' => $female->id,
            'city' => 'Addis Ababa',
            'country' => 'Ethiopia',
            'birth_year' => 1999,
            'education_level' => 'masters',
            'education' => 'MSc Computer Science',
            'occupation' => 'Software Engineer',
            'prayer_level' => 'five_daily',
            'wants_children' => 'yes',
            'willing_to_relocate' => 'open',
            'languages' => ['amharic', 'english', 'arabic'],
            'religiosity_summary' => 'Practicing Muslimah, observes five daily prayers and hijab.',
            'marriage_timeline' => 'within_6_months',
            'bio' => 'Seeking a practicing, family-oriented spouse for a Sharia-compliant nikah.',
            'profile_completed_at' => now(),
        ]);

        SeekerPreference::query()->create([
            'user_id' => $female->id,
            'min_age' => 25,
            'max_age' => 36,
            'preferred_cities' => ['Addis Ababa'],
            'preferred_marital_statuses' => ['never_married'],
            'accepts_existing_marriages' => false,
            'min_prayer_level' => 'five_daily',
            'preferred_education_levels' => ['bachelors', 'masters', 'doctorate'],
            'wants_children' => 'yes',
            'preferred_timelines' => ['within_6_months', 'within_1_year'],
            'preferred_languages' => ['amharic', 'english'],
            'min_compatibility_score' => 65,
            'preferences_completed_at' => now(),
        ]);

        // 5. Verified Male Seeker
        $male = User::query()->create([
            'name' => 'Bilal Mohammed',
            'email' => 'bilal@nikah.test',
            'email_verified_at' => now(),
            'phone' => '+251911300001',
            'phone_verified_at' => now(),
            'identity_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Seeker,
            'gender' => Gender::Male,
            'device_fingerprint' => 'seed-male-device-001',
        ]);

        $maleVerification = IdentityVerification::query()->create([
            'user_id' => $male->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-MALE-0001'),
            'national_id_number_encrypted' => 'FIN-MALE-0001',
            'verified_full_name_encrypted' => 'Bilal Mohammed Ali',
            'verified_date_of_birth_encrypted' => '1996-02-18',
            'verified_age_years' => 30,
            'national_id_verified_at' => now(),
            'liveness_selfie_path' => 'identity-selfies/seed-bilal.jpg',
            'liveness_selfie_hash' => hash('sha256', 'seed-bilal'),
            'liveness_passed' => true,
            'liveness_submitted_at' => now(),
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
            'submitted_at' => now(),
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);
        $maleVerification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();

        SeekerProfile::query()->create([
            'user_id' => $male->id,
            'city' => 'Addis Ababa',
            'country' => 'Ethiopia',
            'birth_year' => 1996,
            'education_level' => 'bachelors',
            'education' => 'BSc Civil Engineering',
            'occupation' => 'Structural Engineer',
            'prayer_level' => 'five_daily',
            'wants_children' => 'yes',
            'willing_to_relocate' => 'open',
            'languages' => ['amharic', 'english'],
            'religiosity_summary' => 'Practicing Muslim committed to sunnah and family values.',
            'marriage_timeline' => 'within_6_months',
            'bio' => 'Ready for serious marriage with full wali and family involvement.',
            'profile_completed_at' => now(),
        ]);

        SeekerPreference::query()->create([
            'user_id' => $male->id,
            'min_age' => 22,
            'max_age' => 32,
            'preferred_cities' => [],
            'preferred_marital_statuses' => ['never_married', 'divorced'],
            'accepts_existing_marriages' => false,
            'min_prayer_level' => 'five_daily',
            'preferred_education_levels' => ['bachelors', 'masters', 'islamic_studies'],
            'wants_children' => 'yes',
            'preferred_timelines' => ['within_6_months', 'within_1_year'],
            'preferred_languages' => ['amharic', 'english'],
            'min_compatibility_score' => 65,
            'preferences_completed_at' => now(),
        ]);

        // 6. Second Verified Female Seeker (assigned to Approved Imam path — ready to test!)
        $maryam = User::query()->create([
            'name' => 'Maryam Yusuf',
            'email' => 'newseeker@nikah.test',
            'email_verified_at' => now(),
            'phone' => '+251911200002',
            'phone_verified_at' => now(),
            'identity_verified_at' => now(),
            'password' => $password,
            'role' => UserRole::Seeker,
            'gender' => Gender::Female,
            'wali_id' => $imam->id,
            'device_fingerprint' => 'seed-maryam-device-001',
        ]);

        $maryamVerification = IdentityVerification::query()->create([
            'user_id' => $maryam->id,
            'national_id_provider' => 'fayda',
            'national_id_hash' => IdentityVerification::hashNationalId('fayda', 'FIN-FEMALE-0002'),
            'national_id_number_encrypted' => 'FIN-FEMALE-0002',
            'verified_full_name_encrypted' => 'Maryam Yusuf',
            'verified_date_of_birth_encrypted' => '1998-09-22',
            'verified_age_years' => 28,
            'national_id_verified_at' => now(),
            'liveness_selfie_path' => 'identity-selfies/seed-maryam.jpg',
            'liveness_selfie_hash' => hash('sha256', 'seed-maryam'),
            'liveness_passed' => true,
            'liveness_submitted_at' => now(),
            'marital_status' => MaritalStatus::NeverMarried,
            'existing_marriages_count' => 0,
            'submitted_at' => now(),
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);
        $maryamVerification->forceFill(['status' => IdentityVerificationStatus::Approved])->save();

        WaliLink::query()->create([
            'ward_id' => $maryam->id,
            'wali_id' => $imam->id,
            'relationship' => WaliRelationship::ApprovedImam,
            'status' => WaliLinkStatus::Approved,
            'reviewed_by_id' => $moderator->id,
            'reviewed_at' => now(),
        ]);

        SeekerProfile::query()->create([
            'user_id' => $maryam->id,
            'city' => 'Adama',
            'country' => 'Ethiopia',
            'birth_year' => 1998,
            'education_level' => 'islamic_studies',
            'education' => 'BA Islamic Studies',
            'occupation' => 'Teacher',
            'prayer_level' => 'five_daily',
            'wants_children' => 'yes',
            'willing_to_relocate' => 'yes',
            'languages' => ['amharic', 'afaan_oromo', 'arabic'],
            'religiosity_summary' => 'Practicing Muslimah seeking a sincere nikah under approved imam supervision.',
            'marriage_timeline' => 'within_1_year',
            'bio' => 'Looking for a kind, practicing spouse committed to building a Muslim home.',
            'profile_completed_at' => now(),
        ]);

        SeekerPreference::query()->create([
            'user_id' => $maryam->id,
            'min_age' => 24,
            'max_age' => 38,
            'preferred_cities' => [],
            'preferred_marital_statuses' => ['never_married', 'divorced', 'widowed'],
            'accepts_existing_marriages' => false,
            'min_prayer_level' => 'five_daily',
            'preferred_education_levels' => [],
            'wants_children' => 'yes',
            'preferred_timelines' => ['within_6_months', 'within_1_year'],
            'preferred_languages' => ['amharic', 'afaan_oromo'],
            'min_compatibility_score' => 60,
            'preferences_completed_at' => now(),
        ]);
    }
}
