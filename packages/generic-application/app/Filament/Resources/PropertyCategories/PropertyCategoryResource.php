<?php

namespace App\Filament\Resources\PropertyCategories;

use App\Filament\Resources\PropertyCategories\Pages\CreatePropertyCategory;
use App\Filament\Resources\PropertyCategories\Pages\EditPropertyCategory;
use App\Filament\Resources\PropertyCategories\Pages\ListPropertyCategories;
use App\Filament\Resources\PropertyCategories\Schemas\PropertyCategoryForm;
use App\Filament\Resources\PropertyCategories\Tables\PropertyCategoriesTable;
use App\Models\PropertyCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PropertyCategoryResource extends Resource
{
    protected static ?string $model = PropertyCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $recordTitleAttribute = 'Kategori Properti';


    public static function getNavigationGroup(): ?string
    {
        return 'Properti';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canViewAny(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister']);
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
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister']);
    }

    public static function form(Schema $schema): Schema
    {
        return PropertyCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PropertyCategoriesTable::configure($table);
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
            'index' => ListPropertyCategories::route('/'),
            'create' => CreatePropertyCategory::route('/create'),
            'edit' => EditPropertyCategory::route('/{record}/edit'),
        ];
    }
}
