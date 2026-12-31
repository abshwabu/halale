<?php

namespace App\Filament\Resources;

use App\Enums\ChatMessageStatus;
use App\Filament\Resources\HeldChatMessageResource\Pages\ListHeldChatMessages;
use App\Filament\Resources\HeldChatMessageResource\Pages\ViewHeldChatMessage;
use App\Models\SupervisedChatMessage;
use App\Models\User;
use App\Services\Chat\SupervisedChatService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class HeldChatMessageResource extends Resource
{
    protected static ?string $model = SupervisedChatMessage::class;

    protected static ?string $navigationLabel = 'Held Messages';

    protected static ?string $modelLabel = 'Held Chat Message';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Supervised Chat Message')
                ->schema([
                    TextEntry::make('chat.proposal_id')->label('Proposal ID'),
                    TextEntry::make('sender.name')->label('Sender'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('hold_reasons')->label('Trigger Reasons')->badge(),
                    TextEntry::make('body')->label('Message Text')->columnSpanFull(),
                    TextEntry::make('created_at')->dateTime(),
                    TextEntry::make('moderation_notes')->visible(fn (SupervisedChatMessage $record): bool => $record->moderation_notes !== null),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('chat.proposal_id')->label('Proposal'),
                TextColumn::make('sender.name')->label('Sender')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('hold_reasons')->badge(),
                TextColumn::make('body')->limit(60),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(array_combine(ChatMessageStatus::values(), ChatMessageStatus::values()))
                    ->default(ChatMessageStatus::HeldForModeration->value),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('approve')
                    ->label('Approve & Deliver')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (SupervisedChatMessage $record): bool => $record->status === ChatMessageStatus::HeldForModeration)
                    ->action(function (SupervisedChatMessage $record): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(SupervisedChatService::class)->approveHeldMessage($record, $staff);
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->color('danger')
                    ->visible(fn (SupervisedChatMessage $record): bool => $record->status === ChatMessageStatus::HeldForModeration)
                    ->schema([
                        Textarea::make('reason')->required()->minLength(5),
                    ])
                    ->action(function (SupervisedChatMessage $record, array $data): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(SupervisedChatService::class)->rejectHeldMessage($record, $staff, (string) $data['reason']);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHeldChatMessages::route('/'),
            'view' => ViewHeldChatMessage::route('/{record}'),
        ];
    }
}
