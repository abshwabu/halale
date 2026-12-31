<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wali_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('pending')->index();

            // Separate National ID verification (encrypted at rest + blind index)
            $table->string('national_id_provider', 64)->nullable();
            $table->string('national_id_hash', 64)->nullable();
            $table->string('national_id_provider_ref', 128)->nullable();
            $table->text('national_id_number_encrypted')->nullable();
            $table->text('verified_full_name_encrypted')->nullable();
            $table->text('verified_date_of_birth_encrypted')->nullable();
            $table->text('provider_payload_encrypted')->nullable();
            $table->unsignedSmallInteger('verified_age_years')->nullable();
            $table->timestamp('national_id_verified_at')->nullable();

            // Separate device fingerprint (must differ from linked ward's device)
            $table->string('device_fingerprint', 128)->nullable()->index();
            $table->timestamp('device_verified_at')->nullable();

            // Recorded moderator video call with explicit consent
            $table->string('video_call_recording_path')->nullable();
            $table->string('video_call_recording_hash', 64)->nullable();
            $table->boolean('video_call_consent_given')->default(false);
            $table->timestamp('video_call_consent_recorded_at')->nullable();
            $table->timestamp('video_call_recorded_at')->nullable();
            $table->foreignId('video_call_moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('video_call_notes')->nullable();

            // Moderator approval
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE wali_verifications
            ADD CONSTRAINT wali_verifications_status_check
            CHECK (status IN ('pending', 'under_review', 'approved', 'rejected'))
        ");

        DB::statement('
            ALTER TABLE wali_verifications
            ADD CONSTRAINT wali_verifications_min_age_check
            CHECK (verified_age_years IS NULL OR verified_age_years >= 18)
        ');

        DB::statement('
            ALTER TABLE wali_verifications
            ADD CONSTRAINT wali_verifications_no_self_review_check
            CHECK (reviewed_by_id IS NULL OR reviewed_by_id <> user_id)
        ');

        DB::statement('
            ALTER TABLE wali_verifications
            ADD CONSTRAINT wali_verifications_no_self_video_call_check
            CHECK (video_call_moderator_id IS NULL OR video_call_moderator_id <> user_id)
        ');

        DB::statement('
            CREATE UNIQUE INDEX wali_verifications_unique_national_id_hash_idx
            ON wali_verifications (national_id_hash)
            WHERE national_id_hash IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('wali_verifications');
    }
};
