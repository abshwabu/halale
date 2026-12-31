<?php

namespace App\Models;

use App\Enums\ChatMessageStatus;
use App\Exceptions\IdentityVerificationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'chat_id',
    'sender_id',
    'body',
    'status',
    'hold_reasons',
    'moderated_by_id',
    'moderated_at',
    'moderation_notes',
    'created_at',
])]
class SupervisedChatMessage extends Model
{
    public $timestamps = false;

    protected $attributes = [
        'status' => 'delivered',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChatMessageStatus::class,
            'hold_reasons' => 'array',
            'moderated_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $message): void {
            if ($message->created_at === null) {
                $message->created_at = now();
            }

            if ($message->hold_reasons === null) {
                $message->hold_reasons = [];
            }
        });

        static::updating(function (self $message): void {
            if ($message->isDirty('body')) {
                throw new IdentityVerificationException(
                    'Supervised chat message content is immutable and cannot be edited.',
                    'chat_message_immutable',
                    403,
                );
            }
        });

        static::deleting(function (): never {
            throw new IdentityVerificationException(
                'Supervised chat messages cannot be deleted.',
                'chat_message_deletion_forbidden',
                403,
            );
        });
    }

    /**
     * @return BelongsTo<SupervisedChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(SupervisedChat::class, 'chat_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by_id');
    }
}
