<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->string('id_document_type', 32)->nullable();
            $table->string('id_document_front_path')->nullable();
            $table->string('id_document_front_hash', 64)->nullable();
            $table->string('id_document_back_path')->nullable();
            $table->string('id_document_back_hash', 64)->nullable();
        });

        DB::statement("
            ALTER TABLE identity_verifications
            ADD CONSTRAINT identity_verifications_doc_type_check
            CHECK (id_document_type IS NULL OR id_document_type IN ('kebele_id', 'fayda_card', 'passport', 'drivers_license'))
        ");

        Schema::table('wali_verifications', function (Blueprint $table) {
            $table->string('id_document_type', 32)->nullable();
            $table->string('id_document_front_path')->nullable();
            $table->string('id_document_front_hash', 64)->nullable();
            $table->string('id_document_back_path')->nullable();
            $table->string('id_document_back_hash', 64)->nullable();
        });

        DB::statement("
            ALTER TABLE wali_verifications
            ADD CONSTRAINT wali_verifications_doc_type_check
            CHECK (id_document_type IS NULL OR id_document_type IN ('kebele_id', 'fayda_card', 'passport', 'drivers_license'))
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE wali_verifications DROP CONSTRAINT IF EXISTS wali_verifications_doc_type_check');
        DB::statement('ALTER TABLE identity_verifications DROP CONSTRAINT IF EXISTS identity_verifications_doc_type_check');

        Schema::table('wali_verifications', function (Blueprint $table) {
            $table->dropColumn([
                'id_document_type',
                'id_document_front_path',
                'id_document_front_hash',
                'id_document_back_path',
                'id_document_back_hash',
            ]);
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropColumn([
                'id_document_type',
                'id_document_front_path',
                'id_document_front_hash',
                'id_document_back_path',
                'id_document_back_hash',
            ]);
        });
    }
};
