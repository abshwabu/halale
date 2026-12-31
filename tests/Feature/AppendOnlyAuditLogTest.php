<?php

namespace Tests\Feature;

use App\Exceptions\ImmutableAuditLogException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppendOnlyAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_eloquent_forbids_updating_audit_log(): void
    {
        $log = $this->seedAuditLog();

        $this->expectException(ImmutableAuditLogException::class);

        $log->action = 'tampered.action';
        $log->save();
    }

    public function test_eloquent_forbids_deleting_audit_log(): void
    {
        $log = $this->seedAuditLog();

        $this->expectException(ImmutableAuditLogException::class);

        $log->delete();
    }

    public function test_postgresql_trigger_forbids_raw_update_on_audit_logs(): void
    {
        $log = $this->seedAuditLog();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('audit_logs is append-only; UPDATE operations are forbidden');

        DB::table('audit_logs')
            ->where('id', $log->id)
            ->update(['action' => 'tampered.action']);
    }

    public function test_postgresql_trigger_forbids_raw_delete_on_audit_logs(): void
    {
        $log = $this->seedAuditLog();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('audit_logs is append-only; DELETE operations are forbidden');

        DB::table('audit_logs')
            ->where('id', $log->id)
            ->delete();
    }

    private function seedAuditLog(): AuditLog
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();

        app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        return AuditLog::query()->firstOrFail();
    }
}
