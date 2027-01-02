<?php

namespace App\Filament\Resources;

use App\Enums\IdentityVerificationStatus;
use App\Filament\Resources\IdentityVerificationResource\Pages\ListIdentityVerifications;
use App\Filament\Resources\IdentityVerificationResource\Pages\ViewIdentityVerification;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\Identity\IdentityVerificationService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class IdentityVerificationResource extends Resource
{
    protected static ?string $model = IdentityVerification::class;

    protected static ?string $navigationLabel = 'Verification Queue';

    protected static ?string $modelLabel = 'Identity Verification';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Applicant & Status')
                ->schema([
                    TextEntry::make('user.name')->label('Applicant'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('national_id_provider')->label('ID Provider'),
                    TextEntry::make('id_document_type')->label('Document Type')->placeholder('—'),
                    TextEntry::make('verified_age_years')->label('Verified Age'),
                    IconEntry::make('liveness_passed')->label('Liveness Verified')->boolean(),
                    TextEntry::make('marital_status')->label('Marital Status'),
                    TextEntry::make('existing_marriages_count')->label('Existing Marriages'),
                    TextEntry::make('submitted_at')->dateTime(),
                    TextEntry::make('rejection_reason')->visible(fn (IdentityVerification $record): bool => $record->rejection_reason !== null),
                ])->columns(2),
            Section::make('Role-Limited Personal Data')
                ->description('Full national ID and date of birth are restricted to Administrators; Moderators see masked values only.')
                ->schema([
                    TextEntry::make('national_id_display')
                        ->label('National ID Number')
                        ->state(function (IdentityVerification $record): string {
                            /** @var User|null $staff */
                            $staff = Auth::user();
                            $raw = (string) ($record->national_id_number_encrypted ?? '');
                            if ($raw === '') {
                                return '—';
                            }

                            if ($staff?->isAdmin()) {
                                return $raw;
                            }

                            return str_repeat('*', max(0, strlen($raw) - 4)).substr($raw, -4);
                        }),
                    TextEntry::make('dob_display')
                        ->label('Verified Date of Birth')
                        ->state(function (IdentityVerification $record): string {
                            /** @var User|null $staff */
                            $staff = Auth::user();
                            $dob = (string) ($record->verified_date_of_birth_encrypted ?? '');
                            if ($dob === '') {
                                return '—';
                            }

                            if ($staff?->isAdmin()) {
                                return $dob;
                            }

                            return substr($dob, 0, 4).'-**-**';
                        }),
                    TextEntry::make('verified_full_name_encrypted')
                        ->label('Verified Full Name')
                        ->visible(fn (): bool => Auth::user() instanceof User && Auth::user()->isAdmin()),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('user.name')->label('Applicant')->searchable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('national_id_provider')->label('Provider'),
                TextColumn::make('verified_age_years')->label('Age'),
                IconColumn::make('liveness_passed')->label('Liveness')->boolean(),
                TextColumn::make('marital_status')->label('Marital Status'),
                TextColumn::make('submitted_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(array_combine(IdentityVerificationStatus::values(), IdentityVerificationStatus::values()))
                    ->default(IdentityVerificationStatus::UnderReview->value),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('approve')
                    ->label('Approve')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (IdentityVerification $record): bool => $record->status === IdentityVerificationStatus::UnderReview)
                    ->action(function (IdentityVerification $record): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(IdentityVerificationService::class)->approve($record, $staff);
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->color('danger')
                    ->visible(fn (IdentityVerification $record): bool => $record->status === IdentityVerificationStatus::UnderReview)
                    ->schema([
                        Textarea::make('reason')->required()->minLength(5),
                    ])
                    ->action(function (IdentityVerification $record, array $data): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(IdentityVerificationService::class)->reject($record, $staff, (string) $data['reason']);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIdentityVerifications::route('/'),
            'view' => ViewIdentityVerification::route('/{record}'),
        ];
    }
}
