<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DenyByDefaultPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/proposals')->assertUnauthorized();
        $this->postJson('/api/proposals', [])->assertUnauthorized();
        $this->getJson('/api/audit-logs')->assertUnauthorized();
    }

    public function test_only_seekers_can_create_proposals(): void
    {
        $wali = User::factory()->wali()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        foreach ([$wali, $moderator, $admin] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson('/api/proposals', [
                'recipient_id' => $recipient->id,
                'intent_statement' => 'Non-seeker attempting to create proposal.',
            ])->assertForbidden();
        }
    }

    public function test_unrelated_seeker_and_unrelated_wali_cannot_view_or_close_proposal(): void
    {
        $assignedWali = User::factory()->wali()->create();
        $otherWali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($assignedWali)->create();
        $otherSeeker = User::factory()->seeker()->create();

        $proposal = app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        foreach ([$otherSeeker, $otherWali] as $outsider) {
            Sanctum::actingAs($outsider);

            $this->getJson("/api/proposals/{$proposal->id}")->assertForbidden();
            $this->postJson("/api/proposals/{$proposal->id}/close", [
                'reason' => 'Unauthorized attempt',
            ])->assertForbidden();

            $this->getJson('/api/proposals')
                ->assertOk()
                ->assertJsonCount(0, 'data');
        }
    }

    public function test_only_recipient_seeker_can_submit_to_wali(): void
    {
        $wali = User::factory()->wali()->create();
        $otherWali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $otherSeeker = User::factory()->seeker()->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        $proposal = app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        foreach ([$requester, $otherSeeker, $wali, $otherWali, $moderator, $admin] as $unauthorized) {
            Sanctum::actingAs($unauthorized);
            $this->postJson("/api/proposals/{$proposal->id}/submit-to-wali")->assertForbidden();
        }
    }

    public function test_only_assigned_wali_can_approve_advance_and_confirm_engagement(): void
    {
        $assignedWali = User::factory()->wali()->create();
        $otherWali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($assignedWali)->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        $service = app(ProposalService::class);
        $proposal = $service->create($requester, $recipient, 'Serious marriage proposal.');
        $proposal = $service->submitToWali($proposal, $recipient);

        // Neither seekers, other wali, moderator, nor admin can forge wali approval.
        foreach ([$requester, $recipient, $otherWali, $moderator, $admin] as $unauthorized) {
            Sanctum::actingAs($unauthorized);
            $this->postJson("/api/proposals/{$proposal->id}/wali-approve")->assertForbidden();
            $this->postJson("/api/proposals/{$proposal->id}/family-meeting")->assertForbidden();
            $this->postJson("/api/proposals/{$proposal->id}/engage")->assertForbidden();
        }
    }

    public function test_proposal_update_and_delete_policies_deny_all_roles_including_admin(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        $proposal = app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');

        foreach ([$requester, $recipient, $wali, $moderator, $admin] as $user) {
            $this->assertFalse(Gate::forUser($user)->allows('update', $proposal));
            $this->assertFalse(Gate::forUser($user)->allows('delete', $proposal));
        }
    }

    public function test_audit_logs_are_only_readable_by_moderator_and_admin_and_never_mutable(): void
    {
        $wali = User::factory()->wali()->create();
        $requester = User::factory()->seeker()->create();
        $recipient = User::factory()->seeker($wali)->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        app(ProposalService::class)->create($requester, $recipient, 'Serious marriage proposal.');
        $log = AuditLog::query()->firstOrFail();

        // Seekers and walis are denied access to audit logs.
        foreach ([$requester, $recipient, $wali] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson('/api/audit-logs')->assertForbidden();
            $this->getJson("/api/audit-logs/{$log->id}")->assertForbidden();
        }

        // Moderator and admin can read audit logs.
        foreach ([$moderator, $admin] as $allowed) {
            Sanctum::actingAs($allowed);
            $this->getJson('/api/audit-logs')->assertOk()->assertJsonCount(1, 'data');
            $this->getJson("/api/audit-logs/{$log->id}")->assertOk();
        }

        // Even admin cannot create, update, or delete audit logs via policy.
        foreach ([$requester, $wali, $moderator, $admin] as $user) {
            $this->assertFalse(Gate::forUser($user)->allows('create', AuditLog::class));
            $this->assertFalse(Gate::forUser($user)->allows('update', $log));
            $this->assertFalse(Gate::forUser($user)->allows('delete', $log));
        }
    }
}
