<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PermanentBanResource\Pages\ListPermanentBans;
use App\Models\PermanentBan;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PermanentBanResource extends Resource
{
    protected static ?string $model = PermanentBan::class;

    protected static ?string $navigationLabel = 'Permanent Bans';

    protected static ?string $modelLabel = 'Permanent Ban';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('user.name')->label('Banned Account')->searchable(),
                TextColumn::make('national_id_hash')
                    ->label('Banned ID Hash')
                    ->formatStateUsing(fn (?string $state): string => $state ? substr($state, 0, 12).'...' : '—'),
                TextColumn::make('device_fingerprint')->label('Banned Device')->placeholder('—'),
                TextColumn::make('reason')->limit(60),
                TextColumn::make('bannedBy.name')->label('Banned By'),
                TextColumn::make('banned_at')->dateTime()->sortable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPermanentBans::route('/'),
        ];
    }
}
