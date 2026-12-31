<?php

namespace Tests\Feature;

use App\Enums\ImamRequestStatus;
use App\Enums\WaliLinkStatus;
use App\Enums\WaliRelationship;
use App\Models\AuditLog;
use App\Models\ComplianceFlag;
use App\Models\User;
use App\Models\WaliLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ImamFallbackAndUnrelatedWardsFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_female_seeker_without_eligible_wali_can_be_assigned_approved_imam_by_moderator(): void
    {
        $femaleSeeker = User::factory()->femaleSeeker()->create();
        $maleSeeker = User::factory()->maleSeeker()->create();
        $regularWali = User::factory()->wali()->create();
        $approvedImam = User::factory()->approvedImam()->create();
        $moderator = User::factory()->moderator()->create();

        // Cannot bypass moderator review by directly linking relationship=approved_imam
        Sanctum::actingAs($femaleSeeker);
        $this->postJson('/api/wali/link', [
            'wali_id' => $approvedImam->id,
            'relationship' => WaliRelationship::ApprovedImam->value,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'imam_requires_moderator_review');

        // Submit moderator-reviewed imam request
        $createResponse = $this->postJson('/api/wali/imam-request', [
            'reason' => 'I am a revert to Islam and do not have a Muslim male guardian in my family.',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.status', ImamRequestStatus::PendingReview->value);

        $requestId = $createResponse->json('data.id');

        // Still cannot receive proposals while imam request is pending
        Sanctum::actingAs($maleSeeker);
        $this->postJson('/api/proposals', [
            'recipient_id' => $femaleSeeker->id,
            'intent_statement' => 'Serious marriage proposal while imam request is pending.',
        ])->assertUnprocessable();

        // Moderator cannot assign a regular non-imam wali
        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/imam-requests/{$requestId}/approve", [
            'imam_id' => $regularWali->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'invalid_approved_imam');

        // Moderator approves with a vetted, approved imam
        $this->postJson("/api/moderation/imam-requests/{$requestId}/approve", [
            'imam_id' => $approvedImam->id,
            'decision_notes' => 'Verified revert circumstances; assigned local approved imam.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ImamRequestStatus::Approved->value)
            ->assertJsonPath('data.assigned_imam_id', $approvedImam->id);

        $this->assertTrue($femaleSeeker->refresh()->hasVerifiedWali());
        $this->assertSame($approvedImam->id, $femaleSeeker->wali_id);

        // Female seeker can now receive proposals under the approved imam
        Sanctum::actingAs($maleSeeker);
        $proposalResponse = $this->postJson('/api/proposals', [
            'recipient_id' => $femaleSeeker->id,
            'intent_statement' => 'Serious marriage proposal under approved imam guardianship.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.wali_id', $approvedImam->id);

        // Approved imam can supervise multiple unrelated women without triggering unrelated-women fraud flag
        $secondWoman = User::factory()->femaleSeeker()->create();
        Sanctum::actingAs($secondWoman);
        $secondReqId = $this->postJson('/api/wali/imam-request', [
            'reason' => 'No surviving male guardians in my family.',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/imam-requests/{$secondReqId}/approve", [
            'imam_id' => $approvedImam->id,
        ])->assertOk();

        $this->assertSame(
            0,
            ComplianceFlag::query()->where('subject_user_id', $approvedImam->id)->count()
        );
    }

    public function test_non_imam_wali_linked_to_unrelated_women_is_flagged_for_compliance(): void
    {
        $wali = User::factory()->wali()->create();
        $womanA = User::factory()->femaleSeeker()->create();
        $womanB = User::factory()->femaleSeeker()->create();
        $moderator = User::factory()->moderator()->create();

        // Woman A links wali with family code FAM-ALPHA
        Sanctum::actingAs($womanA);
        $linkAId = $this->postJson('/api/wali/link', [
            'wali_id' => $wali->id,
            'relationship' => 'father',
            'family_group_code' => 'FAM-ALPHA',
        ])
            ->assertCreated()
            ->assertJsonPath('data.flagged_unrelated_wards', false)
            ->json('data.id');

        // Woman B (different family code FAM-BETA) links the SAME non-imam wali -> FLAGGED!
        Sanctum::actingAs($womanB);
        $linkBId = $this->postJson('/api/wali/link', [
            'wali_id' => $wali->id,
            'relationship' => 'brother',
            'family_group_code' => 'FAM-BETA',
        ])
            ->assertCreated()
            ->assertJsonPath('data.flagged_unrelated_wards', true)
            ->json('data.id');

        $this->assertTrue(WaliLink::query()->findOrFail($linkAId)->flagged_unrelated_wards);
        $this->assertTrue(WaliLink::query()->findOrFail($linkBId)->flagged_unrelated_wards);

        // Compliance flag is visible to moderators
        Sanctum::actingAs($moderator);
        $this->getJson('/api/moderation/compliance-flags?flag_type=wali_linked_to_unrelated_women')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject_user_id', $wali->id)
            ->assertJsonPath('data.0.severity', 'high')
            ->assertJsonPath('data.0.status', 'open');

        // Audit log recorded the compliance flag
        $this->assertTrue(
            AuditLog::query()->where('action', 'wali.flagged_unrelated_women')->exists()
        );
    }

    public function test_non_imam_wali_linked_to_sisters_in_same_family_group_is_not_flagged(): void
    {
        $father = User::factory()->wali()->create();
        $sister1 = User::factory()->femaleSeeker()->create();
        $sister2 = User::factory()->femaleSeeker()->create();

        Sanctum::actingAs($sister1);
        $this->postJson('/api/wali/link', [
            'wali_id' => $father->id,
            'relationship' => 'father',
            'family_group_code' => 'FAM-HASSAN-2026',
        ])
            ->assertCreated()
            ->assertJsonPath('data.flagged_unrelated_wards', false);

        Sanctum::actingAs($sister2);
        $this->postJson('/api/wali/link', [
            'wali_id' => $father->id,
            'relationship' => 'father',
            'family_group_code' => 'fam-hassan-2026',
        ])
            ->assertCreated()
            ->assertJsonPath('data.flagged_unrelated_wards', false);

        $this->assertSame(
            0,
            ComplianceFlag::query()->where('subject_user_id', $father->id)->count()
        );
    }

    public function test_moderator_can_reject_imam_request_and_ward_remains_without_wali(): void
    {
        $femaleSeeker = User::factory()->femaleSeeker()->create();
        $moderator = User::factory()->moderator()->create();

        Sanctum::actingAs($femaleSeeker);
        $reqId = $this->postJson('/api/wali/imam-request', [
            'reason' => 'Requesting imam assignment without sufficient details.',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/imam-requests/{$reqId}/reject", [
            'reason' => 'Please provide documentation confirming no eligible family wali is available.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ImamRequestStatus::Rejected->value);

        $this->assertFalse($femaleSeeker->refresh()->hasVerifiedWali());
        $this->assertNull($femaleSeeker->wali_id);
        $this->assertSame(
            0,
            WaliLink::query()->where('ward_id', $femaleSeeker->id)->where('status', WaliLinkStatus::Approved->value)->count()
        );
    }
}
