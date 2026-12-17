<?php

namespace App\Filament\Resources\Auctions;

use App\Filament\Resources\Auctions\Pages\CreateAuction;
use App\Filament\Resources\Auctions\Pages\EditAuction;
use App\Filament\Resources\Auctions\Pages\ListAuctions;
use App\Filament\Resources\Auctions\Pages\ViewAuction;
use App\Filament\Resources\Auctions\Schemas\AuctionForm;
use App\Filament\Resources\Auctions\Schemas\AuctionInfolist;
use App\Filament\Resources\Auctions\Tables\AuctionsTable;
use App\Models\Auction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class AuctionResource extends Resource
{
    protected static ?string $model = Auction::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Lelang';

    protected static ?string $modelLabel = 'Lelang';

    protected static ?string $pluralModelLabel = 'Lelang';

    public static function getRecordRouteKeyName(): ?string
    {
        return 'slug';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Lelang';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister']);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    /**
     * Open now that lots are entered by hand. Matches canEdit rather than
     * canAccess: a Property Lister can read the inventory but only an Admin
     * changes it, which is how this resource already worked.
     */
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
        return AuctionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AuctionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AuctionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuctions::route('/'),
            'create' => CreateAuction::route('/create'),
            'view' => ViewAuction::route('/{record}'),
            'edit' => EditAuction::route('/{record}/edit'),
        ];
    }
}
