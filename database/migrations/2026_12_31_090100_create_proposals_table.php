<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('wali_id')->constrained('users')->restrictOnDelete();
            $table->string('state', 32)->default('requested')->index();
            $table->text('intent_statement');
            $table->text('close_reason')->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('wali_reviewed_at')->nullable();
            $table->timestamp('supervised_chat_started_at')->nullable();
            $table->timestamp('family_meeting_scheduled_at')->nullable();
            $table->timestamp('engaged_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE proposals
            ADD CONSTRAINT proposals_state_check
            CHECK (state IN ('requested', 'wali_review', 'supervised_chat', 'family_meeting', 'engaged', 'closed'))
        ");
        DB::statement('ALTER TABLE proposals ADD CONSTRAINT proposals_distinct_seekers_check CHECK (requester_id <> recipient_id)');
        DB::statement('ALTER TABLE proposals ADD CONSTRAINT proposals_distinct_wali_check CHECK (wali_id <> requester_id AND wali_id <> recipient_id)');

        // Tracks seeker participation so a partial unique index enforces at most one active/engaged
        // proposal per seeker across both requester and recipient roles.
        Schema::create('proposal_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('seeker_id')->constrained('users')->restrictOnDelete();
            $table->string('participant_role', 16);
            $table->boolean('is_active')->default(true);
            $table->unique(['proposal_id', 'seeker_id']);
        });

        DB::statement("
            ALTER TABLE proposal_participants
            ADD CONSTRAINT proposal_participants_role_check
            CHECK (participant_role IN ('requester', 'recipient'))
        ");

        DB::statement('
            CREATE UNIQUE INDEX proposal_participants_one_active_per_seeker_idx
            ON proposal_participants (seeker_id)
            WHERE is_active = true
        ');

        // Enforce server-side state machine at the PostgreSQL level as defense-in-depth.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_proposal_state_transition()
            RETURNS TRIGGER AS $$
            BEGIN
                IF NEW.state IS NOT DISTINCT FROM OLD.state THEN
                    RETURN NEW;
                END IF;

                IF (OLD.state = 'requested' AND NEW.state IN ('wali_review', 'closed'))
                   OR (OLD.state = 'wali_review' AND NEW.state IN ('supervised_chat', 'closed'))
                   OR (OLD.state = 'supervised_chat' AND NEW.state IN ('family_meeting', 'closed'))
                   OR (OLD.state = 'family_meeting' AND NEW.state IN ('engaged', 'closed'))
                THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'Forbidden proposal state transition from % to %', OLD.state, NEW.state
                    USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER proposals_enforce_state_transition
            BEFORE UPDATE OF state ON proposals
            FOR EACH ROW
            EXECUTE FUNCTION enforce_proposal_state_transition();
        SQL);

        // Automatically maintain proposal_participants on insert and state transitions.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION sync_proposal_participants()
            RETURNS TRIGGER AS $$
            DECLARE
                active_flag BOOLEAN;
            BEGIN
                active_flag := (NEW.state <> 'closed');

                IF TG_OP = 'INSERT' THEN
                    INSERT INTO proposal_participants (proposal_id, seeker_id, participant_role, is_active)
                    VALUES
                        (NEW.id, NEW.requester_id, 'requester', active_flag),
                        (NEW.id, NEW.recipient_id, 'recipient', active_flag);
                ELSIF TG_OP = 'UPDATE' AND NEW.state IS DISTINCT FROM OLD.state THEN
                    UPDATE proposal_participants
                    SET is_active = active_flag
                    WHERE proposal_id = NEW.id;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER proposals_sync_participants
            AFTER INSERT OR UPDATE OF state ON proposals
            FOR EACH ROW
            EXECUTE FUNCTION sync_proposal_participants();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS proposals_sync_participants ON proposals');
        DB::unprepared('DROP FUNCTION IF EXISTS sync_proposal_participants()');
        DB::unprepared('DROP TRIGGER IF EXISTS proposals_enforce_state_transition ON proposals');
        DB::unprepared('DROP FUNCTION IF EXISTS enforce_proposal_state_transition()');

        Schema::dropIfExists('proposal_participants');
        Schema::dropIfExists('proposals');
    }
};
