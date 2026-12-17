<?php

namespace App\Filament\Resources\AuctionDeals;

use App\Filament\Resources\AuctionDeals\Pages\CreateAuctionDeal;
use App\Filament\Resources\AuctionDeals\Pages\EditAuctionDeal;
use App\Filament\Resources\AuctionDeals\Pages\ListAuctionDeals;
use App\Filament\Resources\AuctionDeals\Pages\ViewAuctionDeal;
use App\Filament\Resources\AuctionDeals\Schemas\AuctionDealForm;
use App\Filament\Resources\AuctionDeals\Schemas\AuctionDealInfolist;
use App\Filament\Resources\AuctionDeals\Tables\AuctionDealsTable;
use App\Models\AuctionDeal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class AuctionDealResource extends Resource
{
    protected static ?string $model = AuctionDeal::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Deal Lelang';

    protected static ?string $modelLabel = 'Deal Lelang';

    protected static ?string $pluralModelLabel = 'Deal Lelang';

    public static function getNavigationGroup(): ?string
    {
        return 'Lelang';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister']);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return self::canAccess();
    }

    public static function canEdit($record): bool
    {
        return self::canAccess();
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function form(Schema $schema): Schema
    {
        return AuctionDealForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AuctionDealInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AuctionDealsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuctionDeals::route('/'),
            'create' => CreateAuctionDeal::route('/create'),
            'view' => ViewAuctionDeal::route('/{record}'),
            'edit' => EditAuctionDeal::route('/{record}/edit'),
        ];
    }
}
