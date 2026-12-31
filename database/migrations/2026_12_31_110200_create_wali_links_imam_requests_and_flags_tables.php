<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wali_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('wali_id')->constrained('users')->restrictOnDelete();
            $table->string('relationship', 32);
            $table->string('family_group_code', 64)->nullable()->index();
            $table->string('status', 32)->default('pending')->index();
            $table->boolean('flagged_unrelated_wards')->default(false)->index();
            $table->text('flag_reason')->nullable();
            $table->timestamp('flagged_at')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE wali_links ADD CONSTRAINT wali_links_distinct_users_check CHECK (ward_id <> wali_id)');
        DB::statement("
            ALTER TABLE wali_links
            ADD CONSTRAINT wali_links_relationship_check
            CHECK (relationship IN ('father', 'paternal_grandfather', 'brother', 'paternal_uncle', 'son', 'approved_imam'))
        ");
        DB::statement("
            ALTER TABLE wali_links
            ADD CONSTRAINT wali_links_status_check
            CHECK (status IN ('pending', 'under_review', 'approved', 'rejected', 'revoked'))
        ");

        // Each female seeker may have at most one active (pending/under_review/approved) wali link.
        DB::statement("
            CREATE UNIQUE INDEX wali_links_one_active_per_ward_idx
            ON wali_links (ward_id)
            WHERE status IN ('pending', 'under_review', 'approved')
        ");

        Schema::create('imam_wali_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained('users')->cascadeOnDelete();
            $table->text('reason');
            $table->string('status', 32)->default('pending_review')->index();
            $table->foreignId('assigned_imam_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE imam_wali_requests
            ADD CONSTRAINT imam_wali_requests_status_check
            CHECK (status IN ('pending_review', 'approved', 'rejected'))
        ");
        DB::statement('
            ALTER TABLE imam_wali_requests
            ADD CONSTRAINT imam_wali_requests_no_self_review_check
            CHECK (reviewed_by_id IS NULL OR reviewed_by_id <> ward_id)
        ');
        DB::statement("
            CREATE UNIQUE INDEX imam_wali_requests_one_pending_per_ward_idx
            ON imam_wali_requests (ward_id)
            WHERE status = 'pending_review'
        ");

        Schema::create('compliance_flags', function (Blueprint $table) {
            $table->id();
            $table->string('flag_type', 64)->index();
            $table->string('severity', 16)->default('high');
            $table->foreignId('subject_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('open')->index();
            $table->text('description');
            $table->jsonb('metadata')->default('{}');
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE compliance_flags
            ADD CONSTRAINT compliance_flags_status_check
            CHECK (status IN ('open', 'resolved', 'dismissed'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_flags');
        Schema::dropIfExists('imam_wali_requests');
        Schema::dropIfExists('wali_links');
    }
};
