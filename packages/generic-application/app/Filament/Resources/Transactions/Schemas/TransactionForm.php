<?php

namespace App\Filament\Resources\Transactions\Schemas;

use App\Models\Location;
use App\Models\People;
use App\Models\PropertyCategory;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use App\Models\Property;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Builder;

class TransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('buyer_id')
                    ->label('Buyer')
                    ->relationship(
                        name: 'buyer',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('category', 'Buyer')
                    )
                    ->searchable()
                    ->required()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('whatsapp_number')
                            ->label('WhatsApp')
                            ->tel()
                            ->maxLength(20)
                            ->required()
                            ->placeholder('+62xxxxxxxxxx'),

                        TextInput::make('property_interest')
                            ->label('Property Interest'),

                        TextInput::make('location_interest')
                            ->label('Location Interest'),

                        TextInput::make('min_budget')
                            ->label('Min Budget (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('Rp')
                            ->default(0),
                            
                        TextInput::make('max_budget')
                            ->label('Max Budget (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('Rp')
                            ->default(0),

                        Textarea::make('note')
                            ->label('Catatan')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->createOptionUsing(function (array $data) {
                        $data['category'] = 'Buyer';
                        return People::create($data)->id;
                    }),

                Select::make('notaris_id')
                    ->label('Notaris')
                    ->relationship(
                        name: 'notaris',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('category', 'Notaris')
                    )
                    ->searchable()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('whatsapp_number')
                            ->label('WhatsApp')
                            ->tel()
                            ->maxLength(20)
                            ->required()
                            ->placeholder('+62xxxxxxxxxx'),

                        Textarea::make('note')
                            ->label('Catatan')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->createOptionUsing(function (array $data) {
                        $data['category'] = 'Notaris';
                        return People::create($data)->id;
                    }),
                    
                Select::make('listing_agent_id')
                    ->label('Listing Agent')
                    ->relationship(name: 'listingAgent', titleAttribute: 'name')
                    ->getOptionLabelFromRecordUsing(fn (User $record) => "{$record->name} ({$record->role})")
                    ->searchable()
                    ->preload(),

                TextInput::make('listing_agent_bagi_hasil_percentage')
                    ->label('Listing Agent Bagi Hasil (%)')
                    ->numeric()
                    ->suffix('%')
                    ->default(0)
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.01),

                Select::make('buyer_agent_id')
                    ->label('Buyer Agent')
                    ->relationship(name: 'buyerAgent', titleAttribute: 'name')
                    ->getOptionLabelFromRecordUsing(fn (User $record) => "{$record->name} ({$record->role})")
                    ->searchable()
                    ->preload(),

                TextInput::make('buyer_agent_bagi_hasil_percentage')
                    ->label('Buyer Agent Bagi Hasil (%)')
                    ->numeric()
                    ->suffix('%')
                    ->default(0)
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.01),

                Select::make('property_id')
                    ->label('Property')
                    ->relationship(
                        name: 'property',
                        titleAttribute: 'title',
                        modifyQueryUsing: function (Builder $query, $get) {
                            $currentPropertyId = $get('property_id');
                            
                            return $query->where('status', 'Published')
                                ->when($currentPropertyId, function ($query) use ($currentPropertyId) {
                                    $query->orWhere('id', $currentPropertyId);
                                });
                        }
                    )
                    ->getOptionLabelFromRecordUsing(fn (Model $record) => "{$record->title}")
                    ->searchable(['title'])
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('title')
                            ->label('Judul Properti')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        ToggleButtons::make('type')
                            ->label('Tipe Properti')
                            ->options([
                                'Dijual' => 'Dijual',
                                'Disewakan' => 'Disewakan',
                            ])
                            ->default('Dijual')
                            ->required()
                            ->inline()
                            ->grouped(),

                        Select::make('category_id')
                            ->label('Kategori')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('location_id')
                            ->label('Lokasi')
                            ->relationship('location', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('harga_per')
                            ->label('Harga Per')
                            ->options([
                                'are' => 'Are',
                                'global' => 'Global',
                            ])
                            ->default('global'),

                        TextInput::make('harga_nett')
                            ->label('Harga Nett')
                            ->numeric()
                            ->prefix('Rp')
                            ->minValue(0),

                        TextInput::make('harga_jual')
                            ->label('Harga Jual')
                            ->numeric()
                            ->prefix('Rp')
                            ->minValue(0),

                        TextInput::make('luas_tanah')
                            ->label('Luas Tanah (m²)')
                            ->numeric()
                            ->minValue(0),

                        TextInput::make('luas_bangunan')
                            ->label('Luas Bangunan (m²)')
                            ->numeric()
                            ->minValue(0),

                        TextInput::make('komisi')
                            ->label('Komisi')
                            ->numeric()
                            ->prefix('Rp')
                            ->minValue(0),
                    ])
                    ->createOptionUsing(function (array $data): int {
                        $data['status'] = 'Published';
                        $data['verified_at'] = now();

                        return Property::create($data)->id;
                    })
                    ->required(),
                    
                Select::make('status')
                    ->options([
                        'pending' => 'Pending', 
                        'dalam_proses' => 'Dalam Proses', 
                        'selesai' => 'Selesai'
                    ])
                    ->default('pending')
                    ->required(),

                // Property Status Toggle
                ToggleButtons::make('property_status')
                    ->label('Status Properti')
                    ->options([
                        'available' => 'Masih Ada',
                        'sold' => 'Terjual',
                    ])
                    ->default('sold')
                    ->required()
                    ->inline()
                    ->grouped()
                    ->reactive()
                    ->dehydrated(false),

                TextInput::make('harga_deal_global')
                    ->label('Harga Deal Global')
                    ->required()
                    ->numeric()
                    ->prefix('Rp')
                    ->default(0)
                    ->reactive()
                    ->helperText(function ($state) {
                        if (empty($state)) return '';

                        $value = (int) str_replace(['.', ','], '', $state);

                        $formatValue = function ($number, $divisor, $label) {
                            $formatted = number_format($number / $divisor, 3, ',', '.');
                            // Remove trailing zeros and comma if unnecessary
                            $formatted = rtrim(rtrim($formatted, '0'), ',');
                            return "{$formatted} {$label}";
                        };

                        if ($value >= 1_000_000_000) {
                            return $formatValue($value, 1_000_000_000, 'Miliar');
                        } elseif ($value >= 1_000_000) {
                            return $formatValue($value, 1_000_000, 'Juta');
                        } elseif ($value >= 1_000) {
                            return $formatValue($value, 1_000, 'Ribu');
                        }

                        return '';
                    })
                    ->minValue(0),
                    
                TextInput::make('total_commission')
                    ->label('Total Commission')
                    ->required()
                    ->numeric()
                    ->prefix('Rp')
                    ->reactive()
                    ->helperText(function ($state) {
                        if (empty($state)) return '';

                        $value = (int) str_replace(['.', ','], '', $state);

                        $formatValue = function ($number, $divisor, $label) {
                            $formatted = number_format($number / $divisor, 3, ',', '.');
                            // Remove trailing zeros and comma if unnecessary
                            $formatted = rtrim(rtrim($formatted, '0'), ',');
                            return "{$formatted} {$label}";
                        };

                        if ($value >= 1_000_000_000) {
                            return $formatValue($value, 1_000_000_000, 'Miliar');
                        } elseif ($value >= 1_000_000) {
                            return $formatValue($value, 1_000_000, 'Juta');
                        } elseif ($value >= 1_000) {
                            return $formatValue($value, 1_000, 'Ribu');
                        }

                        return '';
                    })
                    ->minValue(0),
                    
                Repeater::make('commission_payments')
                    ->schema([
                        DatePicker::make('date')
                            ->required()
                            ->default(now()->toDateString()),
                            
                        TextInput::make('amount')
                            ->label('Amount')
                            ->required()
                            ->numeric()
                            ->prefix('Rp')
                            ->minValue(0)
                            ->reactive()
                            ->helperText(function ($state) {
                                if (empty($state)) return '';

                                $value = (int) str_replace(['.', ','], '', $state);

                                $formatValue = function ($number, $divisor, $label) {
                                    $formatted = number_format($number / $divisor, 3, ',', '.');
                                    // Remove trailing zeros and comma if unnecessary
                                    $formatted = rtrim(rtrim($formatted, '0'), ',');
                                    return "{$formatted} {$label}";
                                };

                                if ($value >= 1_000_000_000) {
                                    return $formatValue($value, 1_000_000_000, 'Miliar');
                                } elseif ($value >= 1_000_000) {
                                    return $formatValue($value, 1_000_000, 'Juta');
                                } elseif ($value >= 1_000) {
                                    return $formatValue($value, 1_000, 'Ribu');
                                }

                                return '';
                            }),
                            
                        TextInput::make('notes')
                            ->label('Notes')
                            ->maxLength(255),
                    ])
                    ->defaultItems(0)
                    ->itemLabel(fn (array $state): ?string => 
                        $state['date'] ? 'Payment on ' . $state['date'] . ' - Rp ' . number_format($state['amount'] ?? 0) : null
                    )
                    ->columnSpanFull()
                    ->addActionLabel('Add Payment')
                    ->columns(3),
                    
                Textarea::make('notes')
                    ->label('Additional Notes')
                    ->columnSpanFull(),
                    
                // Hidden field for created_by
                TextInput::make('created_by')
                    ->default(fn () => Auth::id())
                    ->hidden(),
            ]);
    }
}
