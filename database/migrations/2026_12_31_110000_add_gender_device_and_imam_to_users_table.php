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
            $table->string('gender', 16)->nullable()->index();
            $table->string('device_fingerprint', 128)->nullable()->index();
            $table->boolean('is_approved_imam')->default(false)->index();
        });

        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT users_gender_check
            CHECK (gender IS NULL OR gender IN ('male', 'female'))
        ");

        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT users_approved_imam_role_check
            CHECK (NOT is_approved_imam OR role = 'wali')
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_approved_imam_role_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_gender_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['gender', 'device_fingerprint', 'is_approved_imam']);
        });
    }
};
