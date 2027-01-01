<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'city',
    'country',
    'education',
    'education_level',
    'occupation',
    'birth_year',
    'prayer_level',
    'wants_children',
    'willing_to_relocate',
    'languages',
    'religiosity_summary',
    'marriage_timeline',
    'bio',
    'profile_completed_at',
])]
class SeekerProfile extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_year' => 'integer',
            'languages' => 'array',
            'profile_completed_at' => 'datetime',
        ];
    }

    public function isComplete(): bool
    {
        return $this->profile_completed_at !== null
            && $this->prayer_level !== null
            && $this->marriage_timeline !== null
            && $this->wants_children !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
