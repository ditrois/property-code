<?php

namespace App\Filament\Resources\Properties\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Schema;

if (!function_exists('format_price_idr')) {
    /**
     * Format price in Indonesian format (Ribu, Juta, Miliar)
     */
    function format_price_idr($price)
    {
        if ($price === null) {
            return '-';
        }
        
        if ($price >= 1000000000) {
            $value = $price / 1000000000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Miliar';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000000) {
            $value = $price / 1000000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Juta';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000) {
            $value = $price / 1000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Ribu';
            return str_replace(',00', '', $formatted);
        }
        
        return 'Rp ' . number_format($price, 0, ',', '.');
    }
}

class PropertyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Basic Information Section
                Section::make('Basic Information')
                    ->schema([
                        TextEntry::make('title')
                            ->columnSpanFull(),
                            
                        TextEntry::make('type')
                            ->badge(),
                            
                        TextEntry::make('category.name')
                            ->label('Category')
                            ->placeholder('-'),
                            
                        TextEntry::make('lister.name')
                            ->label('Property Lister')
                            ->placeholder('-'),
                            
                        TextEntry::make('location.full_path')
                            ->label('Lokasi')
                            ->columnSpanFull()
                            ->placeholder('-'),
                            
                        TextEntry::make('note_lokasi')
                            ->label('Catatan Lokasi')
                            ->columnSpanFull()
                            ->placeholder('-'),
                            
                        TextEntry::make('status')
                            ->badge(),

                        TextEntry::make('verified_at')
                            ->label('Verifikasi Admin')
                            ->badge()
                            ->state(fn ($record) => $record?->verified_at ? 'Verified' : 'Belum diverifikasi')
                            ->color(fn ($record) => $record?->verified_at ? 'success' : 'warning')
                            ->tooltip(fn ($record) => $record?->verified_at?->format('d M Y H:i')),

                        TextEntry::make('priority')
                            ->label('Prioritas')
                            ->badge()
                            ->placeholder('-'),

                        TextEntry::make('private_details')
                            ->label('Private Details')
                            ->columnSpanFull()
                            ->placeholder('-')
                            ->visible(fn ($record) => 
                                auth()->user()->role !== 'Promotor' || 
                                $record->property_lister_id === auth()->id()
                            ),
                    ])
                    ->columns(3),
                    
                // Pricing Information
                Section::make('Pricing')
                    ->schema([
                        TextEntry::make('harga_nett')
                            ->formatStateUsing(fn ($state) => 'Rp ' . format_price_idr($state))
                            ->placeholder('-')
                            ->visible(fn ($record) => 
                                auth()->user()->role !== 'Social Media Manager' &&
                                (auth()->user()->role !== 'Promotor' || $record->property_lister_id === auth()->id())
                            ),
                            
                        TextEntry::make('hide_price')
                            ->label('Harga di publik & sosmed')
                            ->state(fn ($record) => $record->hide_price ? 'Disembunyikan' : 'Ditampilkan')
                            ->badge(),

                        TextEntry::make('harga_jual')
                            ->formatStateUsing(fn ($state) => 'Rp ' . format_price_idr($state))
                            ->placeholder('-'),
                            
                        TextEntry::make('harga_per')
                            ->formatStateUsing(fn ($state) => $state === 'are' ? 'Per Are' : 'Global')
                            ->badge()
                            ->color(fn ($state) => $state === 'are' ? 'info' : 'primary'),
                            
                        TextEntry::make('komisi')
                            ->placeholder('-')
                            ->visible(fn ($record) => 
                                auth()->user()->role !== 'Social Media Manager' &&
                                (auth()->user()->role !== 'Promotor' || $record->property_lister_id === auth()->id())
                            ),
                            
                        TextEntry::make('pajak')
                            ->placeholder('-'),
                            
                        TextEntry::make('harga_global')
                            ->label('Harga Global')
                            ->formatStateUsing(function ($record) {
                                if ($record->harga_per === 'are' && $record->luas_tanah) {
                                    $hargaGlobal = $record->harga_jual * ($record->luas_tanah / 100);
                                    return 'Rp ' . format_price_idr($hargaGlobal);
                                }
                                return '-';
                            })
                            ->visible(fn ($record) => $record->harga_per === 'are'),
                            
                        // Orang Terkait Section
                        ViewEntry::make('people')
                            ->label('Orang Terkait')
                            ->view('filament.infolists.components.related-people')
                            ->columnSpanFull()
                            ->visible(fn ($record) => 
                                auth()->user()->role !== 'Social Media Manager' &&
                                (auth()->user()->role !== 'Promotor' || $record->property_lister_id === auth()->id())
                            ),
                    ])
                    ->columns(3),
                    
                // Property Details
                Section::make('Property Details')
                    ->schema([
                        TextEntry::make('luas_tanah')
                            ->numeric()
                            ->suffix(' m²')
                            ->placeholder('-'),

                        TextEntry::make('luas_bangunan')
                            ->label('Luas Bangunan')
                            ->numeric()
                            ->suffix(' m²')
                            ->placeholder('-'),

                        TextEntry::make('hadap_ke')
                            ->label('Hadap Ke')
                            ->placeholder('-')
                            ->formatStateUsing(fn ($state) => is_array($state) ? implode(', ', $state) : $state),

                        TextEntry::make('lebar_jalan')
                            ->numeric()
                            ->suffix(' m')
                            ->placeholder('-'),
                            
                        TextEntry::make('lebar_depan')
                            ->numeric()
                            ->suffix(' m')
                            ->placeholder('-'),
                            
                        TextEntry::make('panjang')
                            ->numeric()
                            ->suffix(' m')
                            ->placeholder('-'),
                            
                        TextEntry::make('jumlah_lantai')
                            ->numeric()
                            ->placeholder('-'),
                            
                        TextEntry::make('carport')
                            ->numeric()
                            ->placeholder('-'),
                            
                        IconEntry::make('hook')
                            ->boolean()
                            ->label('Hook'),
                            
                        TextEntry::make('akses_jalan')
                            ->badge()
                            ->placeholder('-'),
                            
                        TextEntry::make('zona')
                            ->label('Zona')
                            ->placeholder('-'),
                            
                        TextEntry::make('titik_koordinat')
                            ->label('Titik Koordinat')
                            ->placeholder('-')
                            ->columnSpanFull()
                            ->visible(fn () => auth()->user()->role !== 'Promotor'),
                    ])
                    ->columns(3),
                    
                // Room Details
                Section::make('Room Details')
                    ->schema([
                        TextEntry::make('jumlah_kamar')
                            ->numeric()
                            ->placeholder('-'),
                            
                        TextEntry::make('luas_kamar')
                            ->placeholder('-'),
                            
                        TextEntry::make('jumlah_kamar_mandi')
                            ->numeric()
                            ->placeholder('-'),
                            
                        TextEntry::make('daya_listrik')
                            ->placeholder('-'),
                            
                        TextEntry::make('air')
                            ->badge()
                            ->placeholder('-'),
                    ])
                    ->columns(3),
                    
                // Media Section
                Section::make('Media')
                    ->schema([
                        // Combined "download all foto + video" — visible to every
                        // role since photos/video carry no per-role restriction.
                        ViewEntry::make('download_all_media')
                            ->hiddenLabel()
                            ->view('filament.infolists.components.media-download-all')
                            ->columnSpanFull()
                            ->visible(fn ($record) => ! empty($record->photos) || ! empty($record->video)),

                        // Property Photos Gallery
                        TextEntry::make('photos')
                            ->label('Property Photos')
                            ->view('filament.infolists.components.media-gallery')
                            ->columnSpanFull()
                            ->visible(fn ($record) => !empty($record->photos)),

                        // SHM Documents
                        TextEntry::make('photo_shm')
                            ->label('SHM Documents')
                            ->view('filament.infolists.components.media-gallery')
                            ->columnSpanFull()
                            ->visible(fn ($record) => 
                                !empty($record->photo_shm) &&
                                auth()->user()->role !== 'Social Media Manager'
                            ),

                        // Denah
                        TextEntry::make('photo_denah')
                            ->label('Denah')
                            ->view('filament.infolists.components.media-gallery')
                            ->columnSpanFull()
                            ->visible(fn ($record) => !empty($record->photo_denah)),

                        // Zona Tanah - Only visible in dashboard
                        TextEntry::make('photo_zona')
                            ->label('Foto Zona Tanah')
                            ->view('filament.infolists.components.media-gallery')
                            ->columnSpanFull()
                            ->visible(fn ($record) => 
                                !empty($record->photo_zona) && 
                                (auth()->user()->role !== 'Promotor' || $record->property_lister_id === auth()->id())
                            ),

                        // Video
                        TextEntry::make('video')
                            ->label('Property Videos')
                            ->view('filament.infolists.components.video-player')
                            ->columnSpanFull()
                            ->visible(fn ($record) => !empty($record->video)),

                        // Google Drive Link
                        TextEntry::make('link_gdrive')
                            ->label('Google Drive')
                            ->placeholder('-')
                            ->copyable(fn ($record) => $record->link_gdrive)
                            ->copyMessage('Google Drive link copied to clipboard')
                            ->copyMessageDuration(1500)
                            ->columnSpanFull()
                            ->visible(fn ($record) => !empty($record->link_gdrive)),
                            
                        // Google Maps Link
                        TextEntry::make('link_gmaps')
                            ->label('Google Maps (Titik Asli)')
                            ->placeholder('-')
                            ->copyable(fn ($record) => $record->link_gmaps)
                            ->copyMessage('Google Maps link copied to clipboard')
                            ->copyMessageDuration(1500)
                            ->columnSpanFull()
                            ->visible(fn ($record) =>
                                !empty($record->link_gmaps)
                                && auth()->user()->role !== 'Promotor'
                            ),

                        TextEntry::make('link_gmaps_share')
                            ->label('Titik Lokasi untuk Dibagikan ke Buyer')
                            ->placeholder('-')
                            ->copyable(fn ($record) => $record->link_gmaps_share)
                            ->copyMessage('Link lokasi buyer disalin')
                            ->copyMessageDuration(1500)
                            ->columnSpanFull()
                            ->visible(fn ($record) =>
                                auth()->user()->role === 'Promotor'
                                && $record->status === 'Published'
                                && filled($record->link_gmaps_share)
                            ),
                    ])
                    ->columnSpanFull(),
                    
                // Additional Information
                Section::make('Additional Information')
                    ->schema([
                        TextEntry::make('selling_points')
                            ->label('Selling Points')
                            ->listWithLineBreaks()
                            ->columnSpanFull()
                            ->placeholder('-'),
                            
                        TextEntry::make('benefit_tambahan')
                            ->label('Additional Benefits')
                            ->listWithLineBreaks()
                            ->columnSpanFull()
                            ->placeholder('-'),
                            
                        TextEntry::make('detail_lainnya')
                            ->label('Other Details')
                            ->columnSpanFull()
                            ->placeholder('-'),
                    ]),
                    
                Section::make('Riwayat Cek Lokasi')
                    ->schema([
                        ViewEntry::make('riwayat_cek_lokasi')
                            ->view('filament.infolists.components.property-riwayat-cek-lokasi')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => auth()->user()?->role !== 'Promotor'
                        && \App\Models\RiwayatCekLokasi::where('property_id', $record?->id)->exists()),

                Section::make('Social Media Posts')
                    ->schema([
                        ViewEntry::make('social_media_posts')
                            ->view('filament.infolists.components.property-social-media-posts')
                            ->columnSpanFull(),
                    ]),

                Section::make('Bukti Konfirmasi Status')
                    ->schema([
                        ViewEntry::make('status_confirmation_history')
                            ->view('filament.infolists.components.property-status-confirmations')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => $record->statusConfirmations()->visibleTo(auth()->user())->exists())
                    ->collapsible(),

                // System Information
                Section::make('System Information')
                    ->schema([
                        TextEntry::make('status_updated_at')
                            ->label('Status Updated')
                            ->dateTime()
                            ->placeholder('-'),
                            
                        TextEntry::make('created_at')
                            ->dateTime()
                            ->placeholder('-'),
                            
                        TextEntry::make('updated_at')
                            ->dateTime()
                            ->placeholder('-'),
                    ])
                    ->columns(3),
            ]);
    }
}
