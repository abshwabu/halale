<?php

namespace App\Models;

use App\Enums\ImamRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ward_id',
    'reason',
    'status',
    'assigned_imam_id',
    'reviewed_by_id',
    'reviewed_at',
    'decision_notes',
])]
class ImamWaliRequest extends Model
{
    protected $attributes = [
        'status' => 'pending_review',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImamRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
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
    public function assignedImam(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_imam_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
