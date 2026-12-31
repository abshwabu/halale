<?php

namespace App\Http\Controllers\Api;

use App\Enums\ChatMessageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\ApproveIdentityVerificationRequest;
use App\Http\Requests\Identity\RejectIdentityVerificationRequest;
use App\Http\Resources\SupervisedChatMessageResource;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\Chat\SupervisedChatService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ChatModerationController extends Controller
{
    public function __construct(
        private readonly SupervisedChatService $chatService,
    ) {}

    public function listHeld(): AnonymousResourceCollection
    {
        Gate::authorize('viewHeld', SupervisedChatMessage::class);

        $held = SupervisedChatMessage::query()
            ->where('status', ChatMessageStatus::HeldForModeration->value)
            ->latest('id')
            ->paginate(30);

        return SupervisedChatMessageResource::collection($held);
    }

    public function approve(
        ApproveIdentityVerificationRequest $request,
        SupervisedChatMessage $message,
    ): SupervisedChatMessageResource {
        Gate::authorize('moderate', $message);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->chatService->approveHeldMessage(
            message: $message,
            moderator: $moderator,
            notes: $request->filled('note') ? $request->string('note')->toString() : null,
        );

        return new SupervisedChatMessageResource($updated);
    }

    public function reject(
        RejectIdentityVerificationRequest $request,
        SupervisedChatMessage $message,
    ): SupervisedChatMessageResource {
        Gate::authorize('moderate', $message);

        /** @var User $moderator */
        $moderator = $request->user();

        $updated = $this->chatService->rejectHeldMessage(
            message: $message,
            moderator: $moderator,
            notes: $request->string('reason')->toString(),
        );

        return new SupervisedChatMessageResource($updated);
    }
}
