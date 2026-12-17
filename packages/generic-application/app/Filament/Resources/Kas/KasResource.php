<?php

namespace App\Filament\Resources\Kas;

use App\Filament\Resources\Kas\Pages\CreateKas;
use App\Filament\Resources\Kas\Pages\EditKas;
use App\Filament\Resources\Kas\Pages\ListKas;
use App\Filament\Resources\Kas\Pages\ViewKas;
use App\Filament\Resources\Kas\Pages\MonthlyIncome;
use App\Filament\Resources\Kas\Schemas\KasForm;
use App\Filament\Resources\Kas\Schemas\KasInfolist;
use App\Filament\Resources\Kas\Tables\KasTable;
use App\Filament\Resources\Kas\Widgets\KasStatsWidget;
use App\Models\Kas;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class KasResource extends Resource
{
    protected static ?string $model = Kas::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Kas';

    protected static ?string $modelLabel = 'Kas';

    protected static ?string $pluralModelLabel = 'Kas';

    public static function getNavigationGroup(): ?string
    {
        return 'Keuangan';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin']);
    }

    public static function form(Schema $schema): Schema
    {
        return KasForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return KasInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KasTable::configure($table);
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
            'index' => ListKas::route('/'),
            'create' => CreateKas::route('/create'),
            // Static report paths must precede the generic record binding.
            'monthly-income' => MonthlyIncome::route('/monthly-income'),
            'view' => ViewKas::route('/{record}'),
            'edit' => EditKas::route('/{record}/edit'),
        ];
    }

    public static function getWidgets(): array
    {
        return [
            KasStatsWidget::class,
        ];
    }
}
