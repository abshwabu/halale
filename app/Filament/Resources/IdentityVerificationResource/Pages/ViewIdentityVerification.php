<?php

namespace App\Filament\Resources\IdentityVerificationResource\Pages;

use App\Filament\Resources\IdentityVerificationResource;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\AuditLogger;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewIdentityVerification extends ViewRecord
{
    protected static string $resource = IdentityVerificationResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var User|null $staff */
        $staff = Auth::user();
        /** @var IdentityVerification $model */
        $model = $this->getRecord();

        app(AuditLogger::class)->record(
            action: 'moderation.viewed_identity_record',
            auditable: $model,
            actor: $staff,
            metadata: [
                'target_user_id' => $model->user_id,
                'full_pii_visible' => $staff?->isAdmin() ?? false,
                'source' => 'filament_panel',
            ],
        );
    }
}
