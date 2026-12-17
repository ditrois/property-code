<?php

namespace App\Filament\Resources\Audios;

use App\Filament\Resources\Audios\Pages\CreateAudio;
use App\Filament\Resources\Audios\Pages\EditAudio;
use App\Filament\Resources\Audios\Pages\ListAudios;
use App\Filament\Resources\Audios\Schemas\AudioForm;
use App\Filament\Resources\Audios\Tables\AudioTable;
use App\Models\Audio;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class AudioResource extends Resource
{
    protected static ?string $model = Audio::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-musical-note';

    protected static ?string $navigationLabel = 'Audio Library';
    protected static ?string $modelLabel = 'Audio';
    protected static ?string $pluralModelLabel = 'Audio';

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public static function getNavigationSort(): ?int
    {
        return 6;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function form(Schema $schema): Schema
    {
        return AudioForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AudioTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAudios::route('/'),
            'create' => CreateAudio::route('/create'),
            'edit' => EditAudio::route('/{record}/edit'),
        ];
    }
}
