<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Filament v5 built-in TOTP 2FA columns (encrypted at rest via model casts)
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();

            // Suspension & permanent ban fields
            $table->timestamp('suspended_until')->nullable()->index();
            $table->text('suspension_reason')->nullable();
            $table->timestamp('banned_at')->nullable()->index();
            $table->text('ban_reason')->nullable();
        });

        Schema::create('user_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained('proposals')->nullOnDelete();
            $table->string('category', 64)->index();
            $table->text('description');
            $table->string('status', 32)->default('open')->index();
            $table->foreignId('assigned_moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE user_reports ADD CONSTRAINT user_reports_distinct_users_check CHECK (reporter_id <> reported_user_id)');
        DB::statement("
            ALTER TABLE user_reports
            ADD CONSTRAINT user_reports_status_check
            CHECK (status IN ('open', 'investigating', 'resolved', 'dismissed'))
        ");
        DB::statement("
            ALTER TABLE user_reports
            ADD CONSTRAINT user_reports_category_check
            CHECK (category IN ('harassment', 'indecent_behavior', 'fake_identity', 'wali_fraud', 'off_platform_solicitation', 'other'))
        ");

        Schema::create('permanent_bans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('national_id_hash', 64)->nullable()->index();
            $table->string('device_fingerprint', 128)->nullable()->index();
            $table->text('reason');
            $table->foreignId('banned_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('banned_at')->useCurrent()->index();
            $table->timestamps();
        });

        DB::statement('
            ALTER TABLE permanent_bans
            ADD CONSTRAINT permanent_bans_at_least_one_identifier_check
            CHECK (user_id IS NOT NULL OR national_id_hash IS NOT NULL OR device_fingerprint IS NOT NULL)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('permanent_bans');
        Schema::dropIfExists('user_reports');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'app_authentication_secret',
                'app_authentication_recovery_codes',
                'suspended_until',
                'suspension_reason',
                'banned_at',
                'ban_reason',
            ]);
        });
    }
};
