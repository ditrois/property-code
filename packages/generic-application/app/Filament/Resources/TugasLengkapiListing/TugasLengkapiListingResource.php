<?php

namespace App\Filament\Resources\TugasLengkapiListing;

use App\Filament\Resources\TugasLengkapiListing\Pages\ListTugasLengkapiListing;
use App\Filament\Resources\TugasLengkapiListing\Schemas\TugasLengkapiListingForm;
use App\Filament\Resources\TugasLengkapiListing\Tables\TugasLengkapiListingTable;
use App\Models\Property;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TugasLengkapiListingResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $recordTitleAttribute = 'Tugas Lengkapi Listing';
    
    protected static ?string $navigationLabel = 'Tugas Lengkapi Listing';
    
    protected static ?string $modelLabel = 'Tugas Lengkapi Listing';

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
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if (in_array($user->role, ['Admin', 'Property Lister'])) {
            return true;
        }

        if ($user->role === 'Promotor') {
            return Property::where('property_lister_id', $user->id)
                ->where('status', 'Published')
                ->exists();
        }

        return false;
    }
    
    public static function getNavigationBadge(): ?string
    {
        $count = Property::query()
            ->where('status', 'Published')
            ->where('property_lister_id', auth()->id())
            ->where(function($query) {
                $query->where(function($q) {
                    // No foto SHM (only for category_id == 3 and shm_not_provided = false)
                    $q->where('category_id', '=', 3)
                      ->where('shm_not_provided', '=', false)
                      ->where(function($subQ) {
                          $subQ->whereNull('photo_shm')
                               ->orWhereJsonLength('photo_shm', 0);
                      });
                })
                ->orWhere(function($q) {
                    // No Google Maps link
                    $q->whereNull('link_gmaps')
                      ->orWhere('link_gmaps', '');
                })
                ->orWhere(function($q) {
                    // No foto zona (only for category_id == 3 and shm_not_provided = false)
                    $q->where('category_id', '=', 3)
                      ->where('shm_not_provided', '=', false)
                      ->where(function($subQ) {
                          $subQ->whereNull('photo_zona')
                               ->orWhereJsonLength('photo_zona', 0);
                      });
                })
                ->orWhere(function($q) {
                    // No orang terkait
                    $q->whereDoesntHave('people');
                })
                ->orWhere(function($q) {
                    // No komisi
                    $q->whereNull('komisi')
                      ->orWhere('komisi', '');
                })
                ->orWhere(function($q) {
                    // No property images or < 3 images
                    $q->whereNull('photos')
                      ->orWhereJsonLength('photos', '<', 3);
                });
            })
            ->count();
            
        return $count > 0 ? (string) $count : null;
    }
    
    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return TugasLengkapiListingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TugasLengkapiListingTable::configure($table);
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
            'index' => ListTugasLengkapiListing::route('/'),
        ];
    }
}
