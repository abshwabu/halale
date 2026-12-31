<?php

namespace Tests\Feature;

use App\Enums\ChatMessageStatus;
use App\Exceptions\IdentityVerificationException;
use App\Models\AuditLog;
use App\Models\Proposal;
use App\Models\SupervisedChat;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupervisedChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_sending_is_blocked_until_wali_joins_and_works_for_both_seekers_and_wali_after_join(): void
    {
        [$proposal, $male, $female, $wali] = $this->createProposalInSupervisedChat();
        $outsider = User::factory()->maleSeeker()->create();

        // 1. Before wali joins -> sending is blocked for both seekers AND wali
        foreach ([$male, $female, $wali] as $participant) {
            Sanctum::actingAs($participant);
            $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
                'body' => 'Assalamu alaikum, can we discuss family expectations?',
            ])
                ->assertUnprocessable()
                ->assertJsonPath('error', 'wali_not_joined');
        }

        // Non-wali cannot call join
        Sanctum::actingAs($male);
        $this->postJson("/api/proposals/{$proposal->id}/chat/join")->assertForbidden();

        // 2. Assigned wali joins -> chat unlocks!
        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal->id}/chat/join")
            ->assertOk()
            ->assertJsonPath('data.wali_joined', true);

        // Outsider is still blocked from reading or sending
        Sanctum::actingAs($outsider);
        $this->getJson("/api/proposals/{$proposal->id}/chat/messages")->assertForbidden();
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Outsider trying to message.',
        ])->assertForbidden();

        // 3. Both seekers and wali can now send clean text messages
        Sanctum::actingAs($male);
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Assalamu alaikum, thank you for allowing this supervised conversation.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', ChatMessageStatus::Delivered->value);

        Sanctum::actingAs($female);
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Wa alaikum assalam, I would like to discuss our long-term family goals.',
        ])->assertCreated();

        Sanctum::actingAs($wali);
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Welcome, I am present here to supervise.',
        ])->assertCreated();

        $this->getJson("/api/proposals/{$proposal->id}/chat/messages")
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function heldMessageProvider(): array
    {
        return [
            'numeric phone international' => ['Call me on +251 911 223 344 tonight', 'phone_number'],
            'numeric phone arabic-indic' => ['رقمي هو ٠٩١١٢٢٣٣٤٤ اتصل بي', 'phone_number'],
            'spelled out digits english' => ['My number is zero nine one one two two three three', 'spelled_out_digits'],
            'spelled out digits amharic' => ['ስልኬ ዜሮ ዘጠኝ አንድ አንድ ሁለት ሁለት ሶስት ነው', 'spelled_out_digits'],
            'spelled out digits afaan oromo' => ['Lakkoofsi koo zeeroo sagal tokko tokko lama sadii afur', 'spelled_out_digits'],
            'spelled out digits arabic' => ['رقمي صفر تسعة واحد واحد اثنين ثلاثة أربعة', 'spelled_out_digits'],
            'http link' => ['Check my profile at https://example.com/me', 'link'],
            'bare domain link' => ['Message me at t.me/secretuser', 'link'],
            'obfuscated dot link' => ['Visit mypage dot com for photos', 'link'],
            'at handle' => ['Add me at @abebe_private right now', 'social_handle'],
            'off-platform app' => ['Let us talk privately on WhatsApp instead', 'social_handle'],
            'indecent english' => ['Send me nude pictures please', 'indecent_language:english'],
            'indecent amharic geez' => ['ራቁት ፎቶ ላኪልኝ', 'indecent_language:amharic'],
            'indecent amharic latin' => ['Stop acting like a shermuta', 'indecent_language:amharic'],
            'indecent afaan oromo' => ['Suuraa qullaa naaf ergi', 'indecent_language:afaan_oromo'],
            'indecent arabic script' => ['ارسل لي صورة عارية الان', 'indecent_language:arabic'],
            'indecent arabic latin' => ['Do not call her sharmoota', 'indecent_language:arabic'],
        ];
    }

    #[DataProvider('heldMessageProvider')]
    public function test_server_holds_prohibited_messages_for_moderator_review(string $body, string $expectedReason): void
    {
        [$proposal, $male, $female, $wali] = $this->createProposalInSupervisedChat(joinWali: true);
        $moderator = User::factory()->moderator()->create();

        Sanctum::actingAs($male);
        $response = $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => $body,
        ]);

        $response->assertAccepted()
            ->assertJsonPath('data.status', ChatMessageStatus::HeldForModeration->value);

        $holdReasons = $response->json('data.hold_reasons');
        $this->assertContains($expectedReason, $holdReasons);

        // Held message is NOT delivered to the other seeker or wali!
        Sanctum::actingAs($female);
        $this->getJson("/api/proposals/{$proposal->id}/chat/messages")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Moderator sees it in the held queue and can reject or approve it.
        Sanctum::actingAs($moderator);
        $this->getJson('/api/moderation/chat-messages/held')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertTrue(
            AuditLog::query()->where('action', 'chat.message_held')->exists()
        );
    }

    public function test_moderator_can_approve_or_reject_held_messages_and_non_moderators_cannot(): void
    {
        [$proposal, $male, $female, $wali] = $this->createProposalInSupervisedChat(joinWali: true);
        $moderator = User::factory()->moderator()->create();

        Sanctum::actingAs($male);
        $msgId = $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Let us move to Telegram @brother123',
        ])->assertAccepted()->json('data.id');

        // Seekers and wali cannot moderate held messages
        foreach ([$male, $female, $wali] as $unauthorized) {
            Sanctum::actingAs($unauthorized);
            $this->getJson('/api/moderation/chat-messages/held')->assertForbidden();
            $this->postJson("/api/moderation/chat-messages/{$msgId}/approve")->assertForbidden();
            $this->postJson("/api/moderation/chat-messages/{$msgId}/reject", [
                'reason' => 'Not allowed',
            ])->assertForbidden();
        }

        // Moderator rejects violating message
        Sanctum::actingAs($moderator);
        $this->postJson("/api/moderation/chat-messages/{$msgId}/reject", [
            'reason' => 'Off-platform contact solicitation is prohibited.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ChatMessageStatus::Rejected->value);

        // Rejected message never appears in group chat
        Sanctum::actingAs($female);
        $this->getJson("/api/proposals/{$proposal->id}/chat/messages")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_no_media_no_disappearing_messages_and_no_deletion_or_editing(): void
    {
        [$proposal, $male, $female, $wali] = $this->createProposalInSupervisedChat(joinWali: true);

        Sanctum::actingAs($male);

        // Media / attachments prohibited -> 422
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Here is a file',
            'image' => UploadedFile::fake()->image('pic.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['image']);

        // Disappearing message fields prohibited -> 422
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Disappearing message',
            'expires_in' => 60,
        ])->assertUnprocessable()->assertJsonValidationErrors(['expires_in']);

        // Send a valid message
        $msgId = $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Permanent supervised message.',
        ])->assertCreated()->json('data.id');

        // No DELETE endpoint exists
        $this->deleteJson("/api/proposals/{$proposal->id}/chat/messages/{$msgId}")->assertNotFound();

        $message = SupervisedChatMessage::query()->findOrFail($msgId);

        // Eloquent forbids deleting
        try {
            $message->delete();
            $this->fail('Expected deletion to be forbidden.');
        } catch (IdentityVerificationException $e) {
            $this->assertSame('chat_message_deletion_forbidden', $e->errorCode);
        }

        // Eloquent forbids editing body
        try {
            $message->body = 'Edited text';
            $message->save();
            $this->fail('Expected body edit to be forbidden.');
        } catch (IdentityVerificationException $e) {
            $this->assertSame('chat_message_immutable', $e->errorCode);
        }

        // PostgreSQL trigger forbids raw DELETE
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('supervised_chat_messages cannot be deleted');
        DB::table('supervised_chat_messages')->where('id', $msgId)->delete();
    }

    public function test_postgresql_trigger_forbids_editing_supervised_chat_message_body(): void
    {
        [$proposal, $male] = $this->createProposalInSupervisedChat(joinWali: true);

        Sanctum::actingAs($male);
        $msgId = $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Original immutable message.',
        ])->assertCreated()->json('data.id');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('supervised_chat_messages body is immutable');
        DB::table('supervised_chat_messages')->where('id', $msgId)->update(['body' => 'Tampered']);
    }

    public function test_chat_expires_after_configurable_period(): void
    {
        config(['chat.expiration_days' => 7]);

        [$proposal, $male] = $this->createProposalInSupervisedChat(joinWali: true);

        $chat = SupervisedChat::query()->where('proposal_id', $proposal->id)->firstOrFail();
        $this->assertSame(7, (int) round(now()->diffInDays($chat->expires_at)));

        Sanctum::actingAs($male);
        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Message before expiration.',
        ])->assertCreated();

        // Advance past configurable 7-day window
        $this->travel(8)->days();

        $this->postJson("/api/proposals/{$proposal->id}/chat/messages", [
            'body' => 'Message after expiration.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'chat_expired');
    }

    /**
     * @return array{0: Proposal, 1: User, 2: User, 3: User}
     */
    private function createProposalInSupervisedChat(bool $joinWali = false): array
    {
        $wali = User::factory()->wali()->create();
        $male = User::factory()->maleSeeker()->create();
        $female = User::factory()->seeker($wali)->create();

        $service = app(ProposalService::class);
        $proposal = $service->create($male, $female, 'Serious marriage proposal.');
        $proposal = $service->submitToWali($proposal, $female);
        $proposal = $service->approveWali($proposal, $wali);

        if ($joinWali) {
            Sanctum::actingAs($wali);
            $this->postJson("/api/proposals/{$proposal->id}/chat/join")->assertOk();
        }

        return [$proposal, $male, $female, $wali];
    }
}
