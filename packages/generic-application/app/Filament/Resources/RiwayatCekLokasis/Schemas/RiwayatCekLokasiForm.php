<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Schemas;

use App\Models\People;
use App\Models\Property;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class RiwayatCekLokasiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('buyer_id')
                    ->label('Buyer')
                    ->relationship(
                        name: 'buyer',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query) => $query
                            ->select(['id', 'name', 'whatsapp_number', 'category'])
                            ->where('category', 'Buyer'),
                    )
                    ->searchable(['name', 'whatsapp_number'])
                    ->getOptionLabelFromRecordUsing(fn (People $record) => $record->name . ' (' . ($record->whatsapp_number ?: '-') . ')')
                    ->required(),

                Select::make('property_id')
                    ->label('Property')
                    ->relationship(
                        name: 'property',
                        titleAttribute: 'title',
                        modifyQueryUsing: fn (Builder $query) => $query->select(['id', 'title', 'slug']),
                    )
                    ->searchable(['title'])
                    ->getOptionLabelFromRecordUsing(fn (Property $record) => $record->title),

                DateTimePicker::make('cek_at')
                    ->label('Tanggal Cek Lokasi')
                    ->default(fn () => now())
                    ->required()
                    ->native(false),

                Textarea::make('note')
                    ->label('Catatan')
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }
}
