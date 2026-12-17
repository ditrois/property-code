<?php

namespace App\Filament\Resources\TugasUpdateStatuses;

use App\Filament\Resources\TugasUpdateStatuses\Pages\ListTugasUpdateStatuses;
use App\Filament\Resources\TugasUpdateStatuses\Schemas\TugasUpdateStatusForm;
use App\Filament\Resources\TugasUpdateStatuses\Tables\TugasUpdateStatusesTable;
use App\Models\Property;
use App\Services\StatusUpdateQueue;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TugasUpdateStatusResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static ?string $recordTitleAttribute = 'Tugas Update Status';

    // This is a queue over existing properties, not a separate CRUD entity.
    // Changes belong to the authorized property actions and evidence form.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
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
        $count = StatusUpdateQueue::query()
            ->where('property_lister_id', auth()->id())
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return TugasUpdateStatusForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TugasUpdateStatusesTable::configure($table);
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
            'index' => ListTugasUpdateStatuses::route('/'),
        ];
    }
}
