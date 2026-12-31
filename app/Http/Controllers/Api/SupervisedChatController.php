<?php

namespace App\Http\Controllers\Api;

use App\Enums\ChatMessageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\SendChatMessageRequest;
use App\Http\Resources\SupervisedChatMessageResource;
use App\Http\Resources\SupervisedChatResource;
use App\Models\Proposal;
use App\Models\SupervisedChat;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Chat\SupervisedChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupervisedChatController extends Controller
{
    public function __construct(
        private readonly SupervisedChatService $chatService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(Request $request, Proposal $proposal): SupervisedChatResource
    {
        /** @var User $user */
        $user = $request->user();
        $chat = SupervisedChat::query()->where('proposal_id', $proposal->id)->firstOrFail();

        if (! $chat->isParticipant($user) && ! $user->isModerator() && ! $user->isAdmin()) {
            abort(403, 'You are not a participant in this supervised chat.');
        }

        return new SupervisedChatResource($chat);
    }

    public function joinAsWali(Request $request, Proposal $proposal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $chat = $this->chatService->joinAsWali($proposal, $user);

        return (new SupervisedChatResource($chat))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Lists ONLY delivered messages in the group chat.
     * Held or rejected messages are never visible to other participants.
     */
    public function listMessages(Request $request, Proposal $proposal): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $chat = SupervisedChat::query()->where('proposal_id', $proposal->id)->firstOrFail();

        if (! $chat->isParticipant($user) && ! $user->isModerator() && ! $user->isAdmin()) {
            abort(403, 'You are not a participant in this supervised chat.');
        }

        if ($user->isModerator() || $user->isAdmin()) {
            $this->auditLogger->record(
                action: 'moderation.viewed_chat',
                auditable: $chat,
                actor: $user,
                metadata: ['proposal_id' => $proposal->id],
            );
        }

        $messages = SupervisedChatMessage::query()
            ->where('chat_id', $chat->id)
            ->where('status', ChatMessageStatus::Delivered->value)
            ->orderBy('id')
            ->paginate(50);

        return SupervisedChatMessageResource::collection($messages);
    }

    public function sendMessage(SendChatMessageRequest $request, Proposal $proposal): JsonResponse
    {
        /** @var User $sender */
        $sender = $request->user();

        $message = $this->chatService->sendMessage(
            proposal: $proposal,
            sender: $sender,
            body: $request->string('body')->toString(),
        );

        $statusCode = $message->status === ChatMessageStatus::HeldForModeration ? 202 : 201;

        return (new SupervisedChatMessageResource($message))
            ->response()
            ->setStatusCode($statusCode);
    }
}
