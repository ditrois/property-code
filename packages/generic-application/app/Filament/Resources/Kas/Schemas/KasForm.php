<?php

namespace App\Filament\Resources\Kas\Schemas;

use App\Models\Kas;
use App\Models\KasUnit;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class KasForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('type')
                    ->label('Tipe')
                    ->options(Kas::getTypes())
                    ->required()
                    ->default(Kas::TYPE_INCOME)
                    ->native(false),

                TextInput::make('amount')
                    ->label('Jumlah')
                    ->required()
                    ->numeric()
                    ->prefix('Rp')
                    ->minValue(0)
                    ->reactive()
                    ->helperText(function ($state) {
                        if (empty($state)) {
                            return '';
                        }

                        $value = (int) str_replace(['.', ','], '', $state);

                        $formatValue = function ($number, $divisor, $label) {
                            $formatted = number_format($number / $divisor, 3, ',', '.');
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

                TextInput::make('description')
                    ->label('Deskripsi')
                    ->required()
                    ->maxLength(255),

                DatePicker::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->required()
                    ->default(now())
                    ->native(false),

                Select::make('category')
                    ->label('Kategori')
                    ->options(Kas::getCategories())
                    ->default(Kas::CATEGORY_OTHER)
                    ->native(false),

                Select::make('kas_unit_id')
                    ->label('Unit Kas')
                    ->relationship('kasUnit', 'name')
                    ->default(fn (): ?int => KasUnit::propertyId())
                    ->searchable()
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Nama Unit')
                            ->required()
                            ->maxLength(255)
                            ->unique('kas_units', 'name'),
                    ])
                    ->editOptionForm([
                        TextInput::make('name')
                            ->label('Nama Unit')
                            ->required()
                            ->maxLength(255)
                            ->unique('kas_units', 'name', ignoreRecord: true),
                    ]),

                Textarea::make('notes')
                    ->label('Catatan')
                    ->columnSpanFull()
                    ->rows(3),

                TextInput::make('created_by')
                    ->default(fn () => Auth::id())
                    ->hidden(),
            ]);
    }
}
