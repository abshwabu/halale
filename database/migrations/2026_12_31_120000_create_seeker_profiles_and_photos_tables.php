<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seeker_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('city', 128)->nullable()->index();
            $table->string('country', 128)->nullable()->index();
            $table->string('education', 128)->nullable();
            $table->string('occupation', 128)->nullable();
            $table->text('religiosity_summary')->nullable();
            $table->string('marriage_timeline', 64)->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('seeker_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('storage_disk', 32)->default('local');
            $table->string('original_path');
            $table->string('mime_type', 64);
            $table->string('sha256_hash', 64);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE seeker_photos
            ADD CONSTRAINT seeker_photos_private_disk_check
            CHECK (storage_disk <> 'public')
        ");

        Schema::create('proposal_photo_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('seeker_approved_at')->nullable();
            $table->timestamp('wali_approved_at')->nullable();
            $table->foreignId('wali_approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'owner_id']);
        });

        DB::statement('
            ALTER TABLE proposal_photo_releases
            ADD CONSTRAINT proposal_photo_releases_distinct_users_check
            CHECK (owner_id <> viewer_id)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_photo_releases');
        Schema::dropIfExists('seeker_photos');
        Schema::dropIfExists('seeker_profiles');
    }
};
