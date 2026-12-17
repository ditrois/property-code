<?php

namespace App\Filament\Resources\Auctions\Schemas;

use App\Support\PrivateMediaUpload;
use App\Services\Lelang\LotDetailChecklist;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/**
 * The facts a buyer asks about that lelang.go.id never sends — the research task.
 *
 * Defined once and used twice: the full auction form shows them in a Detail
 * Tambahan section, and the Tugas Lengkapi Lot modal shows nothing else. Two
 * copies would drift the moment an option list changes.
 */
class AuctionResearchFields
{
    /** @return array<int, mixed> */
    public static function all(): array
    {
        return [
            TextInput::make('titik_koordinat')
                ->label('Titik Maps')
                ->placeholder('Contoh: -8.123456, 115.123456')
                ->maxLength(255),

            TextInput::make('link_gmaps')
                ->label('Link Maps')
                ->url()
                ->maxLength(255)
                ->helperText('Titik atau link — salah satu sudah cukup.'),

            Select::make('zona')
                ->label('Zona')
                ->options([
                    'Kuning' => 'Kuning',
                    'Hijau' => 'Hijau',
                    'Pink' => 'Pink',
                    'Merah' => 'Merah',
                    'Ungu' => 'Ungu',
                    'Biru' => 'Biru',
                ])
                ->searchable(),

            TextInput::make('lebar_jalan')
                ->label('Lebar Jalan')
                ->numeric()
                ->suffix('m'),

            Select::make('akses_jalan')
                ->label('Akses Jalan')
                ->options([
                    'Mobil' => 'Mobil',
                    'Motor' => 'Motor',
                    'Jalan setapak' => 'Jalan setapak',
                ]),

            // Free text, unlike properties.hadap_ke: a lot can face two
            // directions at once, or be a hook, and a compass select cannot say
            // that. The datalist keeps the usual answers one keystroke away
            // without constraining the field.
            TextInput::make('hadap_ke')
                ->label('Hadap Ke')
                ->datalist([
                    'Utara',
                    'Timur Laut',
                    'Timur',
                    'Tenggara',
                    'Selatan',
                    'Barat Daya',
                    'Barat',
                    'Barat Laut',
                    'Hook',
                ])
                ->maxLength(255),

            PrivateMediaUpload::configure(FileUpload::make('photo_bidang'), 'auction/bidang')
                ->label('Screenshot Bidang (Sentuh Tanahku)')
                ->image()
                ->multiple()
                ->reorderable()
                ->columnSpanFull(),

            CheckboxList::make('detail_tidak_tersedia')
                ->label('Tandai Tidak Tersedia')
                ->options(LotDetailChecklist::ITEMS)
                ->columns(2)
                ->columnSpanFull()
                ->helperText('Untuk lot yang memang tidak punya datanya — kendaraan, mesin, atau unit bangunan. Item yang ditandai dianggap selesai.'),
        ];
    }
}
