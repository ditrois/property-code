<?php

namespace App\Filament\Resources\Auctions\Schemas;

use App\Models\Auction;
use App\Support\MediaStorage;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AuctionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Foto')
                    ->schema([
                        ImageEntry::make('photos')
                            ->label('')
                            ->hiddenLabel()
                            ->state(fn ($record) => $record->photos ?? [])
                            ->columnSpanFull()
                            ->stacked(false)
                            ->square()
                            ->size(200),
                    ])
                    ->visible(fn ($record) => ! empty($record->photos)),

                Section::make('Lot Lelang')
                    ->schema([
                        TextEntry::make('title')->label('Judul')->columnSpanFull(),
                        TextEntry::make('kode_lot')->label('Kode Lot')->placeholder('-'),
                        TextEntry::make('external_id')->label('External ID'),
                        TextEntry::make('category')->label('Kategori')->placeholder('-'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('kpknl_name')->label('KPKNL')->placeholder('-'),
                        TextEntry::make('jenis_barang')->label('Jenis Barang')->placeholder('-'),
                        TextEntry::make('jenis_objek')->label('Jenis Objek')->placeholder('-'),
                    ])
                    ->columns(2),

                Section::make('Posting Sosial Media')
                    ->schema([
                        ViewEntry::make('social_reviews')
                            ->view('filament.infolists.components.auction-social-reviews')
                            ->visible(fn () => auth()->user()?->role === 'Admin')->columnSpanFull(),
                        TextEntry::make('social_posting_enabled')
                            ->label('Status')
                            ->state(fn (Auction $record): string => $record->canBePostedToSocialMedia() ? 'Diizinkan' : 'Ditahan')
                            ->badge()
                            ->color(fn (string $state): string => $state === 'Diizinkan' ? 'success' : 'danger'),
                        TextEntry::make('social_posting_disabled_reason')
                            ->label('Alasan')
                            ->placeholder('-')
                            ->visible(fn (Auction $record): bool => ! $record->social_posting_enabled),
                        TextEntry::make('social_posting_disabled_at')
                            ->label('Dinonaktifkan pada')
                            ->dateTime()
                            ->placeholder('-')
                            ->visible(fn (Auction $record): bool => ! $record->social_posting_enabled),
                    ])
                    ->columns(3),

                Section::make('Lokasi')
                    ->schema([
                        TextEntry::make('province')->label('Provinsi')->placeholder('-'),
                        TextEntry::make('kota')->label('Kota/Kab.')->placeholder('-'),
                        TextEntry::make('kecamatan')->label('Kecamatan')->placeholder('-'),
                        TextEntry::make('luas')->label('Luas')->suffix(' m²')->placeholder('-'),
                        TextEntry::make('alamat')->label('Alamat')->placeholder('-')->columnSpanFull(),
                    ])
                    ->columns(4),

                Section::make('Detail Tambahan')
                    ->description('Hasil riset internal — tidak ikut dipublikasikan.')
                    ->schema([
                        TextEntry::make('titik_koordinat')
                            ->label('Titik Maps')
                            ->placeholder(fn (Auction $record): string => self::placeholderFor($record, 'maps')),
                        TextEntry::make('link_gmaps')
                            ->label('Link Maps')
                            ->placeholder(fn (Auction $record): string => self::placeholderFor($record, 'maps'))
                            ->url(fn (?string $state): ?string => $state)
                            ->openUrlInNewTab(),
                        TextEntry::make('zona')
                            ->label('Zona')
                            ->placeholder(fn (Auction $record): string => self::placeholderFor($record, 'zona')),
                        TextEntry::make('lebar_jalan')
                            ->label('Lebar Jalan')
                            ->suffix(' m')
                            ->placeholder(fn (Auction $record): string => self::placeholderFor($record, 'lebar_jalan')),
                        TextEntry::make('akses_jalan')
                            ->label('Akses Jalan')
                            ->placeholder(fn (Auction $record): string => self::placeholderFor($record, 'akses_jalan')),
                        TextEntry::make('hadap_ke')
                            ->label('Hadap Ke')
                            ->placeholder(fn (Auction $record): string => self::placeholderFor($record, 'hadap_ke')),
                        // The screenshot, or — when there is none — the same
                        // found/not-applicable distinction the text entries make.
                        ImageEntry::make('photo_bidang')
                            ->label('Screenshot Bidang (Sentuh Tanahku)')
                            ->state(fn (Auction $record): array => collect($record->photo_bidang ?? [])
                                ->map(fn (string $reference) => MediaStorage::ownedKey($reference))
                                ->filter(fn (?string $key): bool => $key && str_starts_with($key, 'auction/bidang/'))
                                ->values()->all())
                            ->disk(media_disk_name('private'))
                            ->visibility('private')
                            ->columnSpanFull()
                            ->stacked(false)
                            ->size(200)
                            ->visible(fn (Auction $record): bool => ! empty($record->photo_bidang)),
                        TextEntry::make('photo_bidang_status')
                            ->label('Screenshot Bidang (Sentuh Tanahku)')
                            ->state(fn (Auction $record): string => self::placeholderFor($record, 'photo_bidang'))
                            ->visible(fn (Auction $record): bool => empty($record->photo_bidang)),
                    ])
                    ->columns(3),

                Section::make('Harga')
                    ->schema([
                        TextEntry::make('harga_limit')
                            ->label('Harga Limit')
                            ->helperText('Harga yang ditayangkan ke publik.')
                            ->prefix('Rp ')
                            ->numeric(thousandsSeparator: '.')
                            ->weight('bold'),
                        TextEntry::make('nilai_jaminan')
                            ->label('Nilai Jaminan')
                            ->prefix('Rp ')
                            ->numeric(thousandsSeparator: '.')
                            ->placeholder('-'),
                        TextEntry::make('harga_limit_per_are')
                            ->label('Harga Limit / Are')
                            ->helperText('1 are = 100 m². Berdasarkan luas barang pertama.')
                            ->prefix('Rp ')
                            ->numeric(thousandsSeparator: '.')
                            ->state(fn ($record) => $record?->harga_limit_per_are)
                            ->placeholder('Luas tidak diketahui'),
                    ])
                    ->columns(2),

                Section::make('Jadwal')
                    ->schema([
                        TextEntry::make('tanggal_lelang')->label('Tanggal Lelang')->dateTime()->placeholder('-'),
                        TextEntry::make('batas_akhir_penawaran')->label('Batas Akhir Penawaran')->dateTime()->placeholder('-'),
                    ])
                    ->columns(3),

                Section::make('Bukti Kepemilikan')
                    ->schema([
                        TextEntry::make('bukti_kepemilikan')->label('Bukti Kepemilikan')->placeholder('-'),
                        TextEntry::make('bukti_kepemilikan_no')->label('Nomor')->placeholder('-'),
                        TextEntry::make('bukti_kepemilikan_tgl')->label('Tanggal')->date()->placeholder('-'),
                    ])
                    ->columns(3)
                    ->visible(fn ($record) => filled($record->bukti_kepemilikan)),

                Section::make('Penjual')
                    ->schema([
                        TextEntry::make('seller_name')->label('Nama')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('seller_phone')->label('Telepon')->placeholder('-'),
                        TextEntry::make('seller_address')->label('Alamat')->placeholder('-')->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->visible(fn ($record) => filled($record->seller_name)),

                Section::make('Lampiran')
                    ->schema([
                        KeyValueEntry::make('attachments')
                            ->state(function ($record) {
                                $list = $record->attachments ?? [];
                                if (! is_array($list) || empty($list)) {
                                    return ['-' => 'Tidak ada lampiran'];
                                }
                                $out = [];
                                foreach ($list as $i => $att) {
                                    if (is_array($att)) {
                                        $name = $att['name'] ?? $att['fileName'] ?? $att['title'] ?? ('Lampiran '.($i + 1));
                                        $url = $att['fileUrl'] ?? $att['url'] ?? '';
                                        $out[$name] = $url;
                                    }
                                }

                                return $out ?: ['-' => 'Tidak ada lampiran'];
                            })
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => ! empty($record->attachments)),

                Section::make('Detail Lain')
                    ->schema([
                        TextEntry::make('description')->label('Deskripsi')->markdown()->placeholder('-')->columnSpanFull(),
                        TextEntry::make('admin_notes')->label('Catatan Admin')->placeholder('-')->columnSpanFull(),
                    ])
                    ->collapsed(),
            ]);
    }

    /**
     * "Nobody could find it" and "this lot has none" are different facts, and a
     * blank dash says neither. An item an Admin ticked as not applicable — a
     * vehicle lot's zoning, say — says so here.
     */
    private static function placeholderFor(Auction $record, string $item): string
    {
        return in_array($item, (array) ($record->detail_tidak_tersedia ?? []), true)
            ? 'Tidak tersedia'
            : '-';
    }
}
