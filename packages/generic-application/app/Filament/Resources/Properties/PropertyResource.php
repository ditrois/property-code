<?php

namespace App\Filament\Resources\Properties;

use App\Filament\Resources\Properties\Pages\CreateProperty;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Filament\Resources\Properties\Pages\ListProperties;
use App\Filament\Resources\Properties\Pages\ViewProperty;
use App\Filament\Resources\Properties\Schemas\PropertyForm;
use App\Filament\Resources\Properties\Schemas\PropertyInfolist;
use App\Filament\Resources\Properties\Tables\PropertiesTable;
use App\Models\Property;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PropertyResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'Property';

    public static function getRecordRouteKeyName(): ?string
    {
        return 'slug';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Properti';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Social Media Manager', 'Promotor']);
    }

    public static function canViewAny(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Social Media Manager', 'Promotor']);
    }

    public static function canCreate(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canEdit($record): bool
    {        
        if (auth()->user()->role === 'Promotor') {
            return $record->property_lister_id === auth()->id();
        }
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canDelete($record): bool
    {
        if (auth()->user()->role === 'Promotor') {
            return $record->property_lister_id === auth()->id();
        }
        return in_array(auth()->user()?->role, ['Admin', 'Promotor']);
    }

    public static function canDeleteAny(): bool
    {
        return in_array(auth()->user()?->role, ['Admin']);
    }

    public static function canView($record): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Social Media Manager', 'Promotor']);
    }

    public static function form(Schema $schema): Schema
    {
        return PropertyForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PropertyInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PropertiesTable::configure($table);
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
            'index' => ListProperties::route('/'),
            'create' => CreateProperty::route('/create'),
            'view' => ViewProperty::route('/{record}'),
            'edit' => EditProperty::route('/{record}/edit'),
        ];
    }
}
