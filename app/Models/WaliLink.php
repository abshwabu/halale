<?php

namespace App\Models;

use App\Enums\WaliLinkStatus;
use App\Enums\WaliRelationship;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ward_id',
    'wali_id',
    'relationship',
    'family_group_code',
    'status',
    'flagged_unrelated_wards',
    'flag_reason',
    'flagged_at',
    'reviewed_by_id',
    'reviewed_at',
    'rejection_reason',
])]
class WaliLink extends Model
{
    protected $attributes = [
        'status' => 'pending',
        'flagged_unrelated_wards' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relationship' => WaliRelationship::class,
            'status' => WaliLinkStatus::class,
            'flagged_unrelated_wards' => 'boolean',
            'flagged_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isApproved(): bool
    {
        return $this->status === WaliLinkStatus::Approved;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function ward(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ward_id');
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
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
