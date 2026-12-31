<?php

namespace App\Models;

use App\Enums\ProposalState;
use App\Exceptions\DirectStateMutationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'requester_id',
    'recipient_id',
    'wali_id',
    'intent_statement',
])]
class Proposal extends Model
{
    private bool $allowStateMutation = false;

    protected $attributes = [
        'state' => 'requested',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => ProposalState::class,
            'wali_reviewed_at' => 'datetime',
            'supervised_chat_started_at' => 'datetime',
            'family_meeting_scheduled_at' => 'datetime',
            'engaged_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $proposal): void {
            if ($proposal->state !== ProposalState::Requested) {
                throw new DirectStateMutationException(
                    'New proposals must always start in the "requested" state.'
                );
            }
        });

        static::updating(function (self $proposal): void {
            if ($proposal->isDirty('state') && ! $proposal->allowStateMutation) {
                throw new DirectStateMutationException;
            }
        });
    }

    /**
     * Internal hook used exclusively by ProposalStateMachine to persist a validated transition.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function applyStateMachineTransition(ProposalState $nextState, array $attributes = []): void
    {
        $this->allowStateMutation = true;

        try {
            $this->forceFill(array_merge($attributes, [
                'state' => $nextState,
            ]));
            $this->save();
        } finally {
            $this->allowStateMutation = false;
        }
    }

    public function isRequester(User $user): bool
    {
        return $this->requester_id === $user->id;
    }

    public function isRecipient(User $user): bool
    {
        return $this->recipient_id === $user->id;
    }

    public function isAssignedWali(User $user): bool
    {
        return $user->isWali() && $this->wali_id === $user->id;
    }

    public function involvesSeeker(User $user): bool
    {
        return $this->isRequester($user) || $this->isRecipient($user);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeBlockingForSeeker(Builder $query, int $seekerId): Builder
    {
        return $query
            ->where('state', '!=', ProposalState::Closed->value)
            ->where(function (Builder $q) use ($seekerId): void {
                $q->where('requester_id', $seekerId)
                    ->orWhere('recipient_id', $seekerId);
            });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function wali(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wali_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * @return HasOne<SupervisedChat, $this>
     */
    public function supervisedChat(): HasOne
    {
        return $this->hasOne(SupervisedChat::class);
    }

    /**
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }
}
