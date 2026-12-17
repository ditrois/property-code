<?php

namespace App\Filament\Resources\TugasPostingRumah123;

use App\Filament\Resources\TugasPostingRumah123\Pages\ListTugasPostingRumah123;
use App\Filament\Resources\TugasPostingRumah123\Tables\TugasPostingRumah123Table;
use App\Models\Property;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin-only worklist of Published properties not yet posted to rumah123.com.
 * Each row carries a "Posted" button that stamps posted_on_rumah123_at, which
 * removes it from this list and excludes it from future exports.
 */
class TugasPostingRumah123Resource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-on-square';

    protected static ?string $navigationLabel = 'Tugas Posting ke Rumah123';

    protected static ?string $modelLabel = 'Tugas Posting ke Rumah123';

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('status', 'Published')
            ->whereNull('posted_on_rumah123_at');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return TugasPostingRumah123Table::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugasPostingRumah123::route('/'),
        ];
    }
}
