<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Location;
use App\Models\People;
use App\Models\PropertyCategory;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PeopleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                TextInput::make('whatsapp_number')
                    ->label('WhatsApp')
                    ->tel()
                    ->maxLength(20)
                    ->required()
                    ->placeholder('+62xxxxxxxxxx'),

                ToggleButtons::make('category')
                    ->label('Kategori')
                    ->options(fn () =>
                        auth()->user()->role === 'Promotor'
                            ? [
                                'Buyer' => 'Buyer',
                                'Broker' => 'Broker',
                                'Developer' => 'Developer',
                                'Owner' => 'Owner',
                            ]
                            : [
                                'Buyer' => 'Buyer',
                                'Broker' => 'Broker',
                                'Developer' => 'Developer',
                                'Bank' => 'Bank',
                                'Owner' => 'Owner',
                                'Notaris' => 'Notaris',
                            ]
                    )
                    ->default('Buyer')
                    ->required()
                    ->inline()
                    ->grouped()
                    ->reactive(),

                Textarea::make('note')
                    ->label('Catatan')
                    ->maxLength(500),

                Section::make('Buyer Preferences')
                    ->visible(fn ($get) => $get('category') === 'Buyer')
                    ->schema([
                        ToggleButtons::make('buyer_status')
                            ->label('Status')
                            ->options(People::buyerStatusOptions())
                            ->default(People::BUYER_STATUS_SEARCHING)
                            ->inline()
                            ->columnSpanFull(),

                        Select::make('property_categories_interest')
                            ->label('Property Category')
                            ->multiple()
                            ->options(
                                PropertyCategory::orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (PropertyCategory $c) => [$c->id => $c->full_path])
                            )
                            ->searchable()
                            ->preload()
                            ->columnSpanFull(),

                        TextInput::make('property_interest')
                            ->label('Property Interest (free text)')
                            ->columnSpanFull(),

                        Select::make('locations_interest')
                            ->label('Location Interest')
                            ->multiple()
                            ->options(
                                Location::orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (Location $l) => [$l->id => $l->full_path])
                            )
                            ->searchable()
                            ->preload()
                            ->columnSpanFull(),

                        Textarea::make('location_interest_details')
                            ->label('Location Interest Details (free text)')
                            ->rows(2)
                            ->columnSpanFull(),

                        TextInput::make('min_luas_tanah')
                            ->label('Min Luas Tanah (m²)')
                            ->numeric()
                            ->minValue(0),
                        TextInput::make('max_luas_tanah')
                            ->label('Max Luas Tanah (m²)')
                            ->numeric()
                            ->minValue(0),

                        TextInput::make('min_budget')
                            ->label('Min Budget (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('Rp'),
                        TextInput::make('max_budget')
                            ->label('Max Budget (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('Rp'),
                    ])
                    ->columns(2),
            ]);
    }
}
