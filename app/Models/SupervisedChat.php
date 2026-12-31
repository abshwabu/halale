<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'proposal_id',
    'requester_id',
    'recipient_id',
    'wali_id',
    'wali_joined_at',
    'expires_at',
    'closed_at',
])]
class SupervisedChat extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wali_joined_at' => 'datetime',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function hasWaliJoined(): bool
    {
        return $this->wali_joined_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function isParticipant(User $user): bool
    {
        return $user->id === $this->requester_id
            || $user->id === $this->recipient_id
            || $user->id === $this->wali_id;
    }

    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /**
     * @return HasMany<SupervisedChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupervisedChatMessage::class, 'chat_id');
    }
}
