<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ProposalPhotoRelease;
use App\Models\SeekerPhoto;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileAndPhotoPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_opposite_gender_profiles_only_without_swiping_and_photos_hidden_by_default(): void
    {
        Storage::fake('local');

        $wali = User::factory()->wali()->create();
        $male1 = User::factory()->maleSeeker()->create();
        $male2 = User::factory()->maleSeeker()->create();
        $female1 = User::factory()->seeker($wali)->create();
        $female2 = User::factory()->seeker($wali)->create();

        // Update female1 profile and upload a private photo
        Sanctum::actingAs($female1);
        $this->putJson('/api/profile', [
            'city' => 'Addis Ababa',
            'country' => 'Ethiopia',
            'education' => 'MSc Computer Science',
            'marriage_timeline' => 'within_6_months',
        ])->assertOk();

        $uploadRes = $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('portrait.jpg', 400, 400),
            'is_primary' => true,
        ])->assertCreated();

        // Upload response never leaks private storage path or disk
        $uploadRes->assertJsonMissingPath('data.original_path')
            ->assertJsonMissingPath('data.storage_disk');

        // Male viewer sees ONLY verified females (never male2 or self), and photos are hidden
        Sanctum::actingAs($male1);
        $maleBrowse = $this->getJson('/api/seekers')->assertOk();
        $ids = collect($maleBrowse->json('data'))->pluck('id')->all();

        $this->assertContains($female1->id, $ids);
        $this->assertContains($female2->id, $ids);
        $this->assertNotContains($male1->id, $ids);
        $this->assertNotContains($male2->id, $ids);

        // Structured filter works (no swiping)
        $this->getJson('/api/seekers?city=Addis+Ababa')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $female1->id)
            ->assertJsonPath('data.0.photos_hidden', true)
            ->assertJsonPath('data.0.photo_count', 1)
            ->assertJsonMissingPath('data.0.photos')
            ->assertJsonMissingPath('data.0.signed_url');

        // Viewing single opposite-gender profile succeeds with photos hidden; same-gender is 403
        $this->getJson("/api/seekers/{$female1->id}")
            ->assertOk()
            ->assertJsonPath('data.photos_hidden', true)
            ->assertJsonMissingPath('data.signed_url');

        $this->getJson("/api/seekers/{$male2->id}")->assertForbidden();

        // Female viewer sees ONLY verified males
        Sanctum::actingAs($female1);
        $femaleBrowse = $this->getJson('/api/seekers')->assertOk();
        $femaleBrowseIds = collect($femaleBrowse->json('data'))->pluck('id')->all();

        $this->assertContains($male1->id, $femaleBrowseIds);
        $this->assertContains($male2->id, $femaleBrowseIds);
        $this->assertNotContains($female1->id, $femaleBrowseIds);
        $this->assertNotContains($female2->id, $femaleBrowseIds);

        // No swiping endpoints exist
        $this->postJson("/api/seekers/{$male1->id}/swipe", ['direction' => 'right'])->assertNotFound();
        $this->postJson("/api/seekers/{$male1->id}/like")->assertNotFound();
    }

    public function test_postgresql_forbids_storing_photos_on_public_disk(): void
    {
        $seeker = User::factory()->maleSeeker()->create();

        $this->expectException(QueryException::class);

        DB::table('seeker_photos')->insert([
            'user_id' => $seeker->id,
            'storage_disk' => 'public',
            'original_path' => 'public-photos/leaked.jpg',
            'mime_type' => 'image/jpeg',
            'sha256_hash' => hash('sha256', 'fake'),
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_woman_photos_require_both_seeker_and_wali_approval_for_specific_proposal_and_end_on_close(): void
    {
        Storage::fake('local');

        $wali = User::factory()->wali()->create();
        $otherWali = User::factory()->wali()->create();
        $male = User::factory()->maleSeeker()->create();
        $unapprovedMale = User::factory()->maleSeeker()->create();
        $female = User::factory()->seeker($wali)->create();

        // Female uploads private photo
        Sanctum::actingAs($female);
        $photoId = $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('hijab-portrait.jpg', 400, 400),
            'is_primary' => true,
        ])->assertCreated()->json('data.id');

        $photo = SeekerPhoto::query()->findOrFail($photoId);
        Storage::disk('local')->assertExists($photo->original_path);

        // Male initiates proposal to female
        $proposal = app(ProposalService::class)->create($male, $female, 'Serious marriage proposal.');

        // 1. Before any approval -> 403 Forbidden
        Sanctum::actingAs($male);
        $this->getJson("/api/proposals/{$proposal->id}/photos/{$female->id}")->assertForbidden();

        // 2. Female seeker approves alone -> still NOT released (wali approval required for women!)
        Sanctum::actingAs($female);
        $this->postJson("/api/proposals/{$proposal->id}/photos/approve-seeker")
            ->assertOk()
            ->assertJsonPath('data.seeker_approved', true)
            ->assertJsonPath('data.wali_approved', false)
            ->assertJsonPath('data.is_released', false);

        Sanctum::actingAs($male);
        $this->getJson("/api/proposals/{$proposal->id}/photos/{$female->id}")->assertForbidden();

        // Unrelated wali cannot approve
        Sanctum::actingAs($otherWali);
        $this->postJson("/api/proposals/{$proposal->id}/photos/approve-wali")->assertForbidden();

        // 3. Assigned wali approves -> NOW released for this specific proposal!
        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal->id}/photos/approve-wali")
            ->assertOk()
            ->assertJsonPath('data.seeker_approved', true)
            ->assertJsonPath('data.wali_approved', true)
            ->assertJsonPath('data.is_released', true);

        // 4. Approved male requester receives short-lived signed URL
        Sanctum::actingAs($male);
        $listResponse = $this->getJson("/api/proposals/{$proposal->id}/photos/{$female->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.expires_in_seconds', 120);

        $signedUrl = $listResponse->json('data.0.signed_url');
        $this->assertIsString($signedUrl);
        $this->assertStringContainsString('signature=', $signedUrl);
        $this->assertStringContainsString('expires=', $signedUrl);

        // 5. Unapproved client presenting the valid signed URL gets 403 Forbidden!
        Sanctum::actingAs($unapprovedMale);
        $this->get($signedUrl)->assertForbidden();

        // 6. Tampered signed URL gets 403 Forbidden!
        Sanctum::actingAs($male);
        $this->get($signedUrl.'tampered')->assertForbidden();

        // 7. Approved viewer streams watermarked JPEG (never raw original bytes!)
        $streamResponse = $this->get($signedUrl);
        $streamResponse->assertOk();
        $streamResponse->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', (string) $streamResponse->headers->get('Cache-Control'));
        $watermarkTag = $streamResponse->headers->get('X-Watermark-Tag');
        $this->assertNotNull($watermarkTag);
        $this->assertStringContainsString("V{$male->id}-P{$proposal->id}", $watermarkTag);

        $streamedBytes = $streamResponse->getContent();
        $this->assertNotFalse(@imagecreatefromstring((string) $streamedBytes));
        // Must NEVER be identical to the raw original stored on private disk.
        $this->assertNotSame($photo->sha256_hash, hash('sha256', (string) $streamedBytes));

        // Audit log recorded the photo view
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'photo.viewed')
                ->where('actor_id', $male->id)
                ->where('auditable_id', $photo->id)
                ->exists()
        );

        // 8. Proposal closes -> access ends IMMEDIATELY (even for the still-unexpired signed URL!)
        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal->id}/close", [
            'reason' => 'Decided not to proceed.',
        ])->assertOk();

        $release = ProposalPhotoRelease::query()->where('proposal_id', $proposal->id)->firstOrFail();
        $this->assertNotNull($release->revoked_at);

        Sanctum::actingAs($male);
        $this->getJson("/api/proposals/{$proposal->id}/photos/{$female->id}")->assertForbidden();
        $this->get($signedUrl)->assertForbidden();
    }

    public function test_signed_photo_url_expires_after_short_ttl(): void
    {
        Storage::fake('local');

        $wali = User::factory()->wali()->create();
        $male = User::factory()->maleSeeker()->create();
        $female = User::factory()->seeker($wali)->create();

        // Male uploads photo (male only needs his own approval to release to female)
        Sanctum::actingAs($male);
        $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('male-portrait.jpg', 300, 300),
            'is_primary' => true,
        ])->assertCreated();

        $proposal = app(ProposalService::class)->create($male, $female, 'Serious marriage proposal.');

        $this->postJson("/api/proposals/{$proposal->id}/photos/approve-seeker")
            ->assertOk()
            ->assertJsonPath('data.is_released', true);

        Sanctum::actingAs($female);
        $signedUrl = $this->getJson("/api/proposals/{$proposal->id}/photos/{$male->id}")
            ->assertOk()
            ->json('data.0.signed_url');

        // Works immediately
        $this->get($signedUrl)->assertOk();

        // Travel past 120s TTL -> signed URL is rejected with 403
        $this->travel(125)->seconds();
        $this->get($signedUrl)->assertForbidden();
    }

    public function test_watermarks_are_unique_per_viewer(): void
    {
        Storage::fake('local');

        $wali = User::factory()->wali()->create();
        $female = User::factory()->seeker($wali)->create();
        $maleA = User::factory()->maleSeeker()->create();
        $maleB = User::factory()->maleSeeker()->create();

        Sanctum::actingAs($female);
        $this->postJson('/api/profile/photos', [
            'photo' => UploadedFile::fake()->image('unique-wm.jpg', 400, 400),
            'is_primary' => true,
        ])->assertCreated();

        $service = app(ProposalService::class);

        // Proposal 1 with Male A
        $proposal1 = $service->create($maleA, $female, 'Proposal from Male A.');
        Sanctum::actingAs($female);
        $this->postJson("/api/proposals/{$proposal1->id}/photos/approve-seeker")->assertOk();
        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal1->id}/photos/approve-wali")->assertOk();

        Sanctum::actingAs($maleA);
        $urlA = $this->getJson("/api/proposals/{$proposal1->id}/photos/{$female->id}")->assertOk()->json('data.0.signed_url');
        $resA = $this->get($urlA)->assertOk();
        $hashA = hash('sha256', (string) $resA->getContent());
        $tagA = $resA->headers->get('X-Watermark-Tag');

        // Close Proposal 1 so female can receive Proposal 2 from Male B
        $service->close($proposal1, $wali, 'Closed first proposal.');

        // Proposal 2 with Male B
        $proposal2 = $service->create($maleB, $female, 'Proposal from Male B.');
        Sanctum::actingAs($female);
        $this->postJson("/api/proposals/{$proposal2->id}/photos/approve-seeker")->assertOk();
        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal2->id}/photos/approve-wali")->assertOk();

        Sanctum::actingAs($maleB);
        $urlB = $this->getJson("/api/proposals/{$proposal2->id}/photos/{$female->id}")->assertOk()->json('data.0.signed_url');
        $resB = $this->get($urlB)->assertOk();
        $hashB = hash('sha256', (string) $resB->getContent());
        $tagB = $resB->headers->get('X-Watermark-Tag');

        $this->assertNotSame($tagA, $tagB);
        $this->assertNotSame($hashA, $hashB);
    }
}
