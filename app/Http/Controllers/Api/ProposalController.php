<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloseProposalRequest;
use App\Http\Requests\CreateProposalRequest;
use App\Http\Requests\TransitionProposalRequest;
use App\Http\Resources\ProposalResource;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ProposalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ProposalController extends Controller
{
    public function __construct(
        private readonly ProposalService $proposalService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Proposal::class);

        /** @var User $user */
        $user = $request->user();

        $query = Proposal::query()->latest('id');

        if ($user->isSeeker()) {
            $query->where(function (Builder $q) use ($user): void {
                $q->where('requester_id', $user->id)
                    ->orWhere('recipient_id', $user->id);
            });
        } elseif ($user->isWali()) {
            $query->where('wali_id', $user->id);
        } elseif (! $user->isModerator() && ! $user->isAdmin()) {
            $query->whereRaw('1 = 0');
        }

        return ProposalResource::collection($query->paginate(20));
    }

    public function store(CreateProposalRequest $request): JsonResponse
    {
        Gate::authorize('create', Proposal::class);

        /** @var User $requester */
        $requester = $request->user();
        /** @var User $recipient */
        $recipient = User::query()->findOrFail($request->integer('recipient_id'));

        $proposal = $this->proposalService->create(
            requester: $requester,
            recipient: $recipient,
            intentStatement: $request->string('intent_statement')->toString(),
        );

        return (new ProposalResource($proposal))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Proposal $proposal): ProposalResource
    {
        Gate::authorize('view', $proposal);

        return new ProposalResource($proposal);
    }

    public function submitToWali(TransitionProposalRequest $request, Proposal $proposal): ProposalResource
    {
        Gate::authorize('submitToWali', $proposal);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->proposalService->submitToWali(
            proposal: $proposal,
            actor: $actor,
            note: $request->filled('note') ? $request->string('note')->toString() : null,
        );

        return new ProposalResource($updated);
    }

    public function approveWali(TransitionProposalRequest $request, Proposal $proposal): ProposalResource
    {
        Gate::authorize('approveWali', $proposal);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->proposalService->approveWali(
            proposal: $proposal,
            actor: $actor,
            note: $request->filled('note') ? $request->string('note')->toString() : null,
        );

        return new ProposalResource($updated);
    }

    public function advanceToFamilyMeeting(TransitionProposalRequest $request, Proposal $proposal): ProposalResource
    {
        Gate::authorize('advanceToFamilyMeeting', $proposal);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->proposalService->advanceToFamilyMeeting(
            proposal: $proposal,
            actor: $actor,
            note: $request->filled('note') ? $request->string('note')->toString() : null,
        );

        return new ProposalResource($updated);
    }

    public function confirmEngagement(TransitionProposalRequest $request, Proposal $proposal): ProposalResource
    {
        Gate::authorize('confirmEngagement', $proposal);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->proposalService->confirmEngagement(
            proposal: $proposal,
            actor: $actor,
            note: $request->filled('note') ? $request->string('note')->toString() : null,
        );

        return new ProposalResource($updated);
    }

    public function close(CloseProposalRequest $request, Proposal $proposal): ProposalResource
    {
        Gate::authorize('close', $proposal);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->proposalService->close(
            proposal: $proposal,
            actor: $actor,
            reason: $request->string('reason')->toString(),
        );

        return new ProposalResource($updated);
    }
}
