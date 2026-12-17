<?php

namespace App\Filament\Resources\TugasGambarUtama;

use App\Filament\Resources\TugasGambarUtama\Pages\ListTugasGambarUtama;
use App\Filament\Resources\TugasGambarUtama\Tables\TugasGambarUtamaTable;
use App\Models\Property;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Published listings that have media but no primary image chosen yet.
 *
 * A separate queue rather than another row in Tugas Lengkapi Listing, because
 * this is a one-off backlog: `primary_image` is new, so every listing that
 * predates it needs a choice, and the point is to work through them fast. The
 * dropdown is on the table itself for that reason — opening each property to
 * set one field would make a few hundred listings unworkable.
 */
class TugasGambarUtamaResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $navigationLabel = 'Tugas Gambar Utama';

    protected static ?string $modelLabel = 'Tugas Gambar Utama';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public static function getNavigationSort(): ?int
    {
        return 4;
    }

    /**
     * Published listings with something to choose from and nothing chosen.
     *
     * Listings with no photos and no floor plan are excluded: there is nothing
     * to select, so they would be an un-actionable row here. Those already show
     * up in Tugas Lengkapi Listing under "Foto Properti (min. 3)".
     */
    public static function pendingQuery(): Builder
    {
        return Property::query()
            ->where('status', 'Published')
            ->where(function (Builder $query) {
                $query->whereNull('primary_image')
                    ->orWhere('primary_image', '');
            })
            ->where(function (Builder $query) {
                $query->whereJsonLength('photos', '>', 0)
                    ->orWhereJsonLength('photo_denah', '>', 0);
            })
            ->when(
                auth()->user()?->role === 'Promotor',
                // Same rule as every other resource: a Promotor works their own
                // listings. Everyone else sees the whole backlog, which is the
                // point of a queue.
                fn (Builder $query) => $query->where('property_lister_id', auth()->id()),
            );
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

    public static function getNavigationBadge(): ?string
    {
        if (! self::canAccess()) {
            return null;
        }

        $count = self::pendingQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return TugasGambarUtamaTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugasGambarUtama::route('/'),
        ];
    }
}
