<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Location;
use App\Models\PropertyCategory;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Schema;

class PeopleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Basic Information Section
                Section::make('Basic Information')
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nama')
                            ->columnSpanFull()
                            ->size('lg')
                            ->weight('bold'),
                            
                        TextEntry::make('whatsapp_number')
                            ->label('Nomor WhatsApp')
                            ->copyable()
                            ->copyMessage('Nomor WhatsApp disalin ke clipboard')
                            ->copyMessageDuration(1500),
                            
                        TextEntry::make('category')
                            ->label('Kategori')
                            ->badge()
                            ->color(fn ($state) => match($state) {
                                'Buyer' => 'success',
                                'Tenant' => 'info',
                                'Owner' => 'warning',
                                default => 'gray',
                            }),
                            
                        TextEntry::make('created_at')
                            ->label('Dibuat Pada')
                            ->dateTime('d M Y H:i')
                            ->placeholder('-'),
                            
                        TextEntry::make('updated_at')
                            ->label('Diperbarui Pada')
                            ->dateTime('d M Y H:i')
                            ->placeholder('-'),
                    ])
                    ->columns(3),
                    
                // Buyer Information Section (only shown for Buyers)
                Section::make('Informasi Pembelian')
                    ->schema([
                        TextEntry::make('buyer_status')
                            ->label('Status Buyer')
                            ->placeholder('-')
                            ->columnSpanFull(),

                        TextEntry::make('property_categories_interest')
                            ->label('Kategori Properti yang Diminati')
                            ->placeholder('-')
                            ->columnSpanFull()
                            ->state(function ($record) {
                                $ids = $record?->property_categories_interest ?? [];
                                if (empty($ids)) {
                                    return null;
                                }
                                return PropertyCategory::whereIn('id', $ids)
                                    ->get()
                                    ->map(fn (PropertyCategory $c) => $c->full_path)
                                    ->implode(', ');
                            }),

                        TextEntry::make('property_interest')
                            ->label('Minat Properti (catatan)')
                            ->placeholder('-')
                            ->columnSpanFull(),

                        TextEntry::make('locations_interest')
                            ->label('Lokasi yang Diminati')
                            ->placeholder('-')
                            ->columnSpanFull()
                            ->state(function ($record) {
                                $ids = $record?->locations_interest ?? [];
                                if (empty($ids)) {
                                    return null;
                                }
                                return Location::whereIn('id', $ids)
                                    ->get()
                                    ->map(fn (Location $l) => $l->full_path)
                                    ->implode(', ');
                            }),

                        TextEntry::make('location_interest_details')
                            ->label('Detail Lokasi (catatan)')
                            ->placeholder('-')
                            ->columnSpanFull(),

                        TextEntry::make('min_luas_tanah')
                            ->label('Luas Tanah Minimal')
                            ->suffix(' m²')
                            ->placeholder('-'),

                        TextEntry::make('max_luas_tanah')
                            ->label('Luas Tanah Maksimal')
                            ->suffix(' m²')
                            ->placeholder('-'),

                        TextEntry::make('min_budget')
                            ->label('Budget Minimal')
                            ->money('IDR')
                            ->placeholder('-'),

                        TextEntry::make('max_budget')
                            ->label('Budget Maksimal')
                            ->money('IDR')
                            ->placeholder('-'),
                    ])
                    ->columns(2)
                    ->visible(fn ($record) => $record?->category === 'Buyer'),
                    
                // Notes Section
                Section::make('Catatan')
                    ->schema([
                        TextEntry::make('note')
                            ->label('')
                            ->markdown()
                            ->prose()
                            ->placeholder('Tidak ada catatan')
                            ->columnSpanFull(),
                    ]),

                Section::make('Riwayat Transaksi')
                    ->schema([
                        ViewEntry::make('transactions')
                            ->view('filament.infolists.components.people-transactions')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => $record?->transactions()->exists()),

                Section::make('Property Terkait')
                    ->schema([
                        ViewEntry::make('properties')
                            ->view('filament.infolists.components.people-properties')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => $record?->properties()->exists()),

                Section::make('Riwayat Cek Lokasi')
                    ->schema([
                        ViewEntry::make('riwayat_cek_lokasi')
                            ->view('filament.infolists.components.people-riwayat-cek-lokasi')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => auth()->user()?->role !== 'Promotor'
                        && \App\Models\RiwayatCekLokasi::where('buyer_id', $record?->id)->exists()),
            ]);
    }
};