<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Models\Rumah123Area;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                Select::make('parent_id')
                    ->relationship(
                        name: 'parent',
                        titleAttribute: 'name',
                        modifyQueryUsing: function ($query, $get) {
                            $currentId = $get('id');
                            if ($currentId) {
                                $location = \App\Models\Location::with('children')->find($currentId);
                                $excludeIds = $location ? $location->getAllChildrenIds() : [];
                                $excludeIds[] = $currentId;
                                $query->whereNotIn('id', $excludeIds);
                            }
                            return $query;
                        }
                    )
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\Location $record) => $record->full_path)
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->label('Parent Location'),

                Select::make('rumah123_area_id')
                    ->label('Area Rumah123')
                    ->helperText('Pilih area Rumah123 yang sesuai. Kolom ini wajib untuk ekspor Mass Upload ke rumah123.com.')
                    ->searchable()
                    ->nullable()
                    ->placeholder('Cari area, kota, atau provinsi...')
                    ->getSearchResultsUsing(function (string $search): array {
                        return Rumah123Area::query()
                            ->where(function ($q) use ($search) {
                                $q->where('area_name', 'like', "%{$search}%")
                                    ->orWhere('city_name', 'like', "%{$search}%")
                                    ->orWhere('province_name', 'like', "%{$search}%");
                            })
                            ->orderBy('province_name')
                            ->orderBy('city_name')
                            ->orderBy('area_name')
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn (Rumah123Area $a) => [$a->id => $a->display_label])
                            ->all();
                    })
                    ->getOptionLabelUsing(fn ($value) => Rumah123Area::find($value)?->display_label),

                TextInput::make('rumah123_code')
                    ->label('Kode Rumah123')
                    ->nullable()
                    ->maxLength(255),
            ]);
    }
}
