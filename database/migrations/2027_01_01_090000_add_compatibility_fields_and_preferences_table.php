<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seeker_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->string('education_level', 32)->nullable();
            $table->string('prayer_level', 32)->nullable();
            $table->string('wants_children', 16)->nullable();
            $table->string('willing_to_relocate', 16)->nullable();
            $table->jsonb('languages')->default('[]');
            $table->timestamp('profile_completed_at')->nullable()->index();
        });

        DB::statement("
            ALTER TABLE seeker_profiles
            ADD CONSTRAINT seeker_profiles_prayer_level_check
            CHECK (prayer_level IS NULL OR prayer_level IN ('five_daily', 'mostly', 'improving'))
        ");
        DB::statement("
            ALTER TABLE seeker_profiles
            ADD CONSTRAINT seeker_profiles_wants_children_check
            CHECK (wants_children IS NULL OR wants_children IN ('yes', 'no', 'open'))
        ");
        DB::statement("
            ALTER TABLE seeker_profiles
            ADD CONSTRAINT seeker_profiles_relocate_check
            CHECK (willing_to_relocate IS NULL OR willing_to_relocate IN ('yes', 'no', 'open'))
        ");

        Schema::create('seeker_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('min_age')->default(18);
            $table->unsignedSmallInteger('max_age')->default(60);
            $table->jsonb('preferred_cities')->default('[]');
            $table->jsonb('preferred_marital_statuses')->default('[]');
            $table->boolean('accepts_existing_marriages')->default(false);
            $table->string('min_prayer_level', 32)->nullable();
            $table->jsonb('preferred_education_levels')->default('[]');
            $table->string('wants_children', 16)->default('open');
            $table->jsonb('preferred_timelines')->default('[]');
            $table->jsonb('preferred_languages')->default('[]');
            $table->unsignedSmallInteger('min_compatibility_score')->default(60);
            $table->timestamp('preferences_completed_at')->nullable()->index();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE seeker_preferences ADD CONSTRAINT seeker_preferences_age_range_check CHECK (min_age >= 18 AND max_age >= min_age AND max_age <= 99)');
        DB::statement('ALTER TABLE seeker_preferences ADD CONSTRAINT seeker_preferences_min_score_check CHECK (min_compatibility_score >= 0 AND min_compatibility_score <= 100)');
        DB::statement("
            ALTER TABLE seeker_preferences
            ADD CONSTRAINT seeker_preferences_min_prayer_check
            CHECK (min_prayer_level IS NULL OR min_prayer_level IN ('five_daily', 'mostly', 'improving'))
        ");
        DB::statement("
            ALTER TABLE seeker_preferences
            ADD CONSTRAINT seeker_preferences_wants_children_check
            CHECK (wants_children IN ('yes', 'no', 'open'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('seeker_preferences');

        DB::statement('ALTER TABLE seeker_profiles DROP CONSTRAINT IF EXISTS seeker_profiles_relocate_check');
        DB::statement('ALTER TABLE seeker_profiles DROP CONSTRAINT IF EXISTS seeker_profiles_wants_children_check');
        DB::statement('ALTER TABLE seeker_profiles DROP CONSTRAINT IF EXISTS seeker_profiles_prayer_level_check');

        Schema::table('seeker_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'birth_year',
                'education_level',
                'prayer_level',
                'wants_children',
                'willing_to_relocate',
                'languages',
                'profile_completed_at',
            ]);
        });
    }
};
