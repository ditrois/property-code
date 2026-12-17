<?php

namespace App\Filament\Resources\People;

use App\Filament\Resources\People\Pages\CreatePeople;
use App\Filament\Resources\People\Pages\EditPeople;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPeople;
use App\Filament\Resources\People\Schemas\PeopleForm;
use App\Filament\Resources\People\Schemas\PeopleInfolist;
use App\Filament\Resources\People\Tables\PeopleTable;
use App\Models\People;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PeopleResource extends Resource
{
    protected static ?string $model = People::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'People';

    public static function getNavigationGroup(): ?string
    {
        return 'Penjualan';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canViewAny(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canCreate(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canEdit($record): bool
    {
        if (auth()->user()->role === 'Promotor') {
            return $record->created_by === auth()->id();
        }
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canDelete($record): bool
    {
        if (auth()->user()->role === 'Promotor') {
            return $record->created_by === auth()->id();
        }
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function canView($record): bool
    {
        if (auth()->user()->role === 'Promotor') {
            return $record->created_by === auth()->id();
        }
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function form(Schema $schema): Schema
    {
        return PeopleForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PeopleInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PeopleTable::configure($table);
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
            'index' => ListPeople::route('/'),
            'create' => CreatePeople::route('/create'),
            'view' => ViewPeople::route('/{record}'),
            'edit' => EditPeople::route('/{record}/edit'),
        ];
    }
}
