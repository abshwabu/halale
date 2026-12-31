<?php

namespace App\Filament\Resources\HeldChatMessageResource\Pages;

use App\Filament\Resources\HeldChatMessageResource;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\AuditLogger;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewHeldChatMessage extends ViewRecord
{
    protected static string $resource = HeldChatMessageResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var User|null $staff */
        $staff = Auth::user();
        /** @var SupervisedChatMessage $model */
        $model = $this->getRecord();

        app(AuditLogger::class)->record(
            action: 'moderation.viewed_chat_message',
            auditable: $model,
            actor: $staff,
            metadata: [
                'chat_id' => $model->chat_id,
                'sender_id' => $model->sender_id,
                'source' => 'filament_panel',
            ],
        );
    }
}
