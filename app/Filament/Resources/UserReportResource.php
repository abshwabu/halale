<?php

namespace App\Filament\Resources;

use App\Enums\ReportStatus;
use App\Filament\Resources\UserReportResource\Pages\ListUserReports;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Moderation\ModerationService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class UserReportResource extends Resource
{
    protected static ?string $model = UserReport::class;

    protected static ?string $navigationLabel = 'User Reports';

    protected static ?string $modelLabel = 'User Report';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('reporter.name')->label('Reporter')->searchable(),
                TextColumn::make('reportedUser.name')->label('Reported User')->searchable(),
                TextColumn::make('category')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('description')->limit(60),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(array_combine(ReportStatus::values(), ReportStatus::values()))
                    ->default(ReportStatus::Open->value),
            ])
            ->recordActions([
                Action::make('resolve')
                    ->label('Update Status')
                    ->schema([
                        Select::make('status')
                            ->options(array_combine(ReportStatus::values(), ReportStatus::values()))
                            ->required(),
                        Textarea::make('resolution_notes')->required()->minLength(5),
                    ])
                    ->action(function (UserReport $record, array $data): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(ModerationService::class)->resolveReport(
                            report: $record,
                            staff: $staff,
                            status: ReportStatus::from((string) $data['status']),
                            resolutionNotes: (string) $data['resolution_notes'],
                        );
                    }),
                Action::make('suspend')
                    ->label('Suspend User')
                    ->color('warning')
                    ->schema([
                        DateTimePicker::make('suspended_until')->required()->after('now'),
                        Textarea::make('reason')->required()->minLength(5),
                    ])
                    ->action(function (UserReport $record, array $data): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(ModerationService::class)->suspendUser(
                            target: $record->reportedUser,
                            staff: $staff,
                            until: CarbonImmutable::parse((string) $data['suspended_until']),
                            reason: (string) $data['reason'],
                        );
                    }),
                Action::make('ban')
                    ->label('Permanent Ban (ID & Device)')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('reason')->required()->minLength(5),
                    ])
                    ->action(function (UserReport $record, array $data): void {
                        /** @var User $staff */
                        $staff = Auth::user();
                        app(ModerationService::class)->permanentlyBan(
                            target: $record->reportedUser,
                            staff: $staff,
                            reason: (string) $data['reason'],
                        );
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUserReports::route('/'),
        ];
    }
}
