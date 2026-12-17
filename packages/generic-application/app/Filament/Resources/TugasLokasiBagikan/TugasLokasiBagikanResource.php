<?php

namespace App\Filament\Resources\TugasLokasiBagikan;

use App\Filament\Resources\TugasLokasiBagikan\Pages\ListTugasLokasiBagikan;
use App\Filament\Resources\TugasLokasiBagikan\Tables\TugasLokasiBagikanTable;
use App\Models\Property;
use App\Services\BuyerShareLocationBacklog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TugasLokasiBagikanResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $navigationLabel = 'Tugas Titik Lokasi Buyer';

    protected static ?string $modelLabel = 'Titik Lokasi Buyer';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public static function getNavigationSort(): ?int
    {
        return 5;
    }

    public static function pendingQuery(): Builder
    {
        $propertyListerId = auth()->user()?->role === 'Promotor' ? auth()->id() : null;

        return app(BuyerShareLocationBacklog::class)->query($propertyListerId);
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister', 'Promotor'], true);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return TugasLokasiBagikanTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugasLokasiBagikan::route('/'),
        ];
    }
}
