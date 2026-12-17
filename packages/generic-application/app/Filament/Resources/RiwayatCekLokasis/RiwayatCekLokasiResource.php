<?php

namespace App\Filament\Resources\RiwayatCekLokasis;

use App\Filament\Resources\RiwayatCekLokasis\Pages\CreateRiwayatCekLokasi;
use App\Filament\Resources\RiwayatCekLokasis\Pages\EditRiwayatCekLokasi;
use App\Filament\Resources\RiwayatCekLokasis\Pages\ListRiwayatCekLokasis;
use App\Filament\Resources\RiwayatCekLokasis\Pages\ViewRiwayatCekLokasi;
use App\Filament\Resources\RiwayatCekLokasis\Schemas\RiwayatCekLokasiForm;
use App\Filament\Resources\RiwayatCekLokasis\Schemas\RiwayatCekLokasiInfolist;
use App\Filament\Resources\RiwayatCekLokasis\Tables\RiwayatCekLokasisTable;
use App\Models\RiwayatCekLokasi;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RiwayatCekLokasiResource extends Resource
{
    protected static ?string $model = RiwayatCekLokasi::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationLabel = 'Riwayat Cek Lokasi';
    protected static ?string $modelLabel = 'Riwayat Cek Lokasi';
    protected static ?string $pluralModelLabel = 'Riwayat Cek Lokasi';

    public static function getNavigationGroup(): ?string
    {
        return 'Properti';
    }

    public static function getNavigationSort(): ?int
    {
        return 4;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor']);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (auth()->user()?->role === 'Promotor') {
            $query->where('created_by', auth()->id());
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return RiwayatCekLokasiForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RiwayatCekLokasiInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RiwayatCekLokasisTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRiwayatCekLokasis::route('/'),
            'create' => CreateRiwayatCekLokasi::route('/create'),
            'view' => ViewRiwayatCekLokasi::route('/{record}'),
            'edit' => EditRiwayatCekLokasi::route('/{record}/edit'),
        ];
    }
}
