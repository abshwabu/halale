<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'min_age',
    'max_age',
    'preferred_cities',
    'preferred_marital_statuses',
    'accepts_existing_marriages',
    'min_prayer_level',
    'preferred_education_levels',
    'wants_children',
    'preferred_timelines',
    'preferred_languages',
    'min_compatibility_score',
    'preferences_completed_at',
])]
class SeekerPreference extends Model
{
    protected $attributes = [
        'min_age' => 18,
        'max_age' => 60,
        'accepts_existing_marriages' => false,
        'wants_children' => 'open',
        'min_compatibility_score' => 60,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_age' => 'integer',
            'max_age' => 'integer',
            'preferred_cities' => 'array',
            'preferred_marital_statuses' => 'array',
            'accepts_existing_marriages' => 'boolean',
            'preferred_education_levels' => 'array',
            'preferred_timelines' => 'array',
            'preferred_languages' => 'array',
            'min_compatibility_score' => 'integer',
            'preferences_completed_at' => 'datetime',
        ];
    }

    public function isComplete(): bool
    {
        return $this->preferences_completed_at !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
