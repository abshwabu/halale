<?php

namespace App\Models;

use App\Enums\ProposalState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'proposal_id',
    'owner_id',
    'viewer_id',
    'seeker_approved_at',
    'wali_approved_at',
    'wali_approved_by_id',
    'revoked_at',
])]
class ProposalPhotoRelease extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seeker_approved_at' => 'datetime',
            'wali_approved_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isEffectivelyActive(Proposal $proposal, User $owner): bool
    {
        if ($proposal->state === ProposalState::Closed) {
            return false;
        }

        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->seeker_approved_at === null) {
            return false;
        }

        if ($owner->isFemale()) {
            return $this->wali_approved_at !== null
                && $this->wali_approved_by_id !== null
                && $this->wali_approved_by_id === $proposal->wali_id;
        }

        return true;
    }

    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function waliApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wali_approved_by_id');
    }
}
