<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supervised_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->unique()->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('wali_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('wali_joined_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        // Text-only, non-deletable, non-disappearing supervised chat messages.
        Schema::create('supervised_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('supervised_chats')->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->string('status', 32)->default('delivered')->index();
            $table->jsonb('hold_reasons')->default('[]');
            $table->foreignId('moderated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->text('moderation_notes')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        DB::statement("
            ALTER TABLE supervised_chat_messages
            ADD CONSTRAINT supervised_chat_messages_status_check
            CHECK (status IN ('delivered', 'held_for_moderation', 'rejected'))
        ");

        // Enforce "no deletion" at the PostgreSQL level.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_supervised_chat_message_delete()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'supervised_chat_messages cannot be deleted'
                    USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER supervised_chat_messages_no_delete
            BEFORE DELETE ON supervised_chat_messages
            FOR EACH ROW
            EXECUTE FUNCTION prevent_supervised_chat_message_delete();
        SQL);

        // Enforce message body immutability at the PostgreSQL level.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_supervised_chat_message_body_edit()
            RETURNS TRIGGER AS $$
            BEGIN
                IF NEW.body IS DISTINCT FROM OLD.body THEN
                    RAISE EXCEPTION 'supervised_chat_messages body is immutable'
                        USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER supervised_chat_messages_immutable_body
            BEFORE UPDATE OF body ON supervised_chat_messages
            FOR EACH ROW
            EXECUTE FUNCTION prevent_supervised_chat_message_body_edit();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS supervised_chat_messages_immutable_body ON supervised_chat_messages');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_supervised_chat_message_body_edit()');
        DB::unprepared('DROP TRIGGER IF EXISTS supervised_chat_messages_no_delete ON supervised_chat_messages');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_supervised_chat_message_delete()');

        Schema::dropIfExists('supervised_chat_messages');
        Schema::dropIfExists('supervised_chats');
    }
};
