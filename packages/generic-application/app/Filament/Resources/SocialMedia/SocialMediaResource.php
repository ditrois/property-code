<?php

namespace App\Filament\Resources\SocialMedia;

use App\Filament\Resources\SocialMedia\Pages\CreateSocialMedia;
use App\Filament\Resources\SocialMedia\Pages\EditSocialMedia;
use App\Filament\Resources\SocialMedia\Pages\ListSocialMedia;
use App\Filament\Resources\SocialMedia\Pages\ViewSocialMedia;
use App\Filament\Resources\SocialMedia\Schemas\SocialMediaForm;
use App\Filament\Resources\SocialMedia\Schemas\SocialMediaInfolist;
use App\Filament\Resources\SocialMedia\Tables\SocialMediaTable;
use App\Models\SocialMedia;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SocialMediaResource extends Resource
{
    protected static ?string $model = SocialMedia::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $recordTitleAttribute = 'Social Media';

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public static function getNavigationSort(): ?int
    {
        return 5;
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

    public static function canView($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function form(Schema $schema): Schema
    {
        return SocialMediaForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SocialMediaInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SocialMediaTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialMedia::route('/'),
            'create' => CreateSocialMedia::route('/create'),
            'view' => ViewSocialMedia::route('/{record}'),
            'edit' => EditSocialMedia::route('/{record}/edit'),
        ];
    }
}
