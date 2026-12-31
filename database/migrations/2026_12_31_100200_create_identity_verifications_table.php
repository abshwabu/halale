<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('pending')->index();

            // National ID verification (provider-abstracted, Fayda first)
            $table->string('national_id_provider', 64)->nullable();
            $table->string('national_id_hash', 64)->nullable();
            $table->string('national_id_provider_ref', 128)->nullable();
            $table->text('national_id_number_encrypted')->nullable();
            $table->text('verified_full_name_encrypted')->nullable();
            $table->text('verified_date_of_birth_encrypted')->nullable();
            $table->text('provider_payload_encrypted')->nullable();
            $table->unsignedSmallInteger('verified_age_years')->nullable();
            $table->timestamp('national_id_verified_at')->nullable();

            // Liveness selfie (stored on private disk, never public)
            $table->string('liveness_selfie_path')->nullable();
            $table->string('liveness_selfie_hash', 64)->nullable();
            $table->string('liveness_challenge_token', 128)->nullable();
            $table->boolean('liveness_passed')->default(false);
            $table->timestamp('liveness_submitted_at')->nullable();

            // Marital status declaration including existing marriages
            $table->string('marital_status', 32)->nullable();
            $table->unsignedSmallInteger('existing_marriages_count')->default(0);
            $table->text('existing_marriages_details_encrypted')->nullable();

            // Manual moderator approval
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE identity_verifications
            ADD CONSTRAINT identity_verifications_status_check
            CHECK (status IN ('pending', 'under_review', 'approved', 'rejected'))
        ");

        // Enforce 18+ at the PostgreSQL database level.
        DB::statement('
            ALTER TABLE identity_verifications
            ADD CONSTRAINT identity_verifications_min_age_check
            CHECK (verified_age_years IS NULL OR verified_age_years >= 18)
        ');

        // Enforce valid marital status and existing marriage counts at the PostgreSQL database level.
        DB::statement("
            ALTER TABLE identity_verifications
            ADD CONSTRAINT identity_verifications_marital_status_check
            CHECK (
                marital_status IS NULL
                OR marital_status IN ('never_married', 'divorced', 'widowed', 'married')
            )
        ");

        DB::statement("
            ALTER TABLE identity_verifications
            ADD CONSTRAINT identity_verifications_existing_marriages_check
            CHECK (
                marital_status IS NULL
                OR (marital_status = 'married' AND existing_marriages_count >= 1 AND existing_marriages_count <= 3)
                OR (marital_status <> 'married' AND existing_marriages_count = 0)
            )
        ");

        // A moderator cannot review or approve their own identity verification.
        DB::statement('
            ALTER TABLE identity_verifications
            ADD CONSTRAINT identity_verifications_no_self_review_check
            CHECK (reviewed_by_id IS NULL OR reviewed_by_id <> user_id)
        ');

        // Enforce one account per national ID via keyed blind-index hash.
        DB::statement('
            CREATE UNIQUE INDEX identity_verifications_unique_national_id_hash_idx
            ON identity_verifications (national_id_hash)
            WHERE national_id_hash IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verifications');
    }
};
