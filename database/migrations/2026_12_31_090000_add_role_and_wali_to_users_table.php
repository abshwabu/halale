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
            $table->string('role', 32)->default('seeker')->index();
            $table->foreignId('wali_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('seeker', 'wali', 'moderator', 'admin'))");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_wali_not_self_check CHECK (wali_id IS NULL OR wali_id <> id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_wali_not_self_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wali_id');
            $table->dropColumn('role');
        });
    }
};
