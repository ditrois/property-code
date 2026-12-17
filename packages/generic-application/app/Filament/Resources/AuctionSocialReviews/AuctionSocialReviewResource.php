<?php

namespace App\Filament\Resources\AuctionSocialReviews;

use App\Filament\Actions\AuctionSocialReviewActions;
use App\Filament\Resources\Auctions\AuctionResource;
use App\Models\Auction;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AuctionSocialReviewResource extends Resource
{
    protected static ?string $model = Auction::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationLabel = 'Verifikasi Posting Lelang';

    protected static ?string $pluralModelLabel = 'Verifikasi Posting Lelang';

    public static function getNavigationGroup(): ?string
    {
        return 'Lelang';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Auction::where('status', 'active')->where('social_review_status', 'pending')->count();
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('batas_akhir_penawaran')->columns([
            ImageColumn::make('cover_photo')->label('Foto')->square(),
            TextColumn::make('title')->label('Lot')->searchable()->wrap()->description(fn (Auction $record) => $record->kota.' · '.$record->luas.' m²')
                ->extraAttributes(['style' => 'min-width: 220px'])->url(fn (Auction $record) => AuctionResource::getUrl('view', ['record' => $record])),
            TextColumn::make('kota')->label('Lokasi')->description(fn ($record) => $record->alamat)->wrap()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('luas')->suffix(' m²')->label('Luas')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('harga_limit')->money('IDR', decimalPlaces: 0)->label('Harga limit'),
            TextColumn::make('batas_akhir_penawaran')->dateTime('d/m/Y H:i')->timezone('Asia/Makassar')->label('Batas (WITA)'),
            TextColumn::make('social_review_status')->label('Verifikasi')->formatStateUsing(fn (Auction $record) => $record->socialReviewLabel())->badge(),
            TextColumn::make('social_cleanup_status')->label('Antrean Buffer')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
        ])->recordActions([
            Action::make('view')->label('Detail / riwayat')->url(fn (Auction $record) => AuctionResource::getUrl('view', ['record' => $record])),
            ...AuctionSocialReviewActions::all(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuctionSocialReviews::route('/')];
    }
}
