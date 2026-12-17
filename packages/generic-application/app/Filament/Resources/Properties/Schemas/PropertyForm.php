<?php

namespace App\Filament\Resources\Properties\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Schema;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Section;
use Filament\Support\RawJs;
use App\Models\Location;
use App\Models\PropertyCategory;
use App\Models\People;
use App\Support\PropertyPrimaryImage;
use App\Support\PrivateMediaUpload;
use Filament\Schemas\Components\Utilities\Get;

class PropertyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Umum')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul Properti')
                            ->required()
                            ->columnSpan(2)
                            ->maxLength(255),
                            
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
                        
                        // Only show the select field for admin users
                        Select::make('property_lister_id')
                            ->label('Property Lister')
                            ->relationship(
                                'lister',
                                'name',
                                fn ($query) => auth()->user()->role === 'Admin' 
                                    ? $query 
                                    : $query->where('id', auth()->id())
                            )
                            ->default(auth()->id())
                            ->dehydrateStateUsing(fn ($state) => $state ?? auth()->id())
                            ->visible(fn () => auth()->user()->role === 'Admin')
                            ->searchable()
                            ->preload(),


                        Select::make('primary_image_selection')
                            ->label('Gambar Utama')
                            ->placeholder('Pilih foto atau denah')
                            ->options(fn (Get $get): array => PropertyPrimaryImage::options(
                                $get('photos'),
                                $get('photo_denah'),
                            ))
                            ->allowHtml()
                            ->native(false)
                            ->helperText('Frame pertama pada video Buffer. Pilihannya diambil dari Foto Properti dan Foto Denah di bawah — simpan ulang setelah menambah atau menghapus media.')
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => PropertyPrimaryImage::hasOptions(
                                $get('photos'),
                                $get('photo_denah'),
                            )),

                        Hidden::make('primary_image'),

                        Toggle::make('shm_not_provided')
                            ->label('Pemilik tidak mau memberikan SHM')
                            ->helperText('Centang jika pemilik properti tidak bersedia memberikan foto dokumen SHM')
                            ->columnSpanFull(),
                        
                        // Hidden field for non-admin users to ensure their ID is set
                        Hidden::make('property_lister_id')
                            ->default(auth()->id())
                            ->dehydrateStateUsing(fn ($state) => $state ?? auth()->id())
                            ->visible(fn () => auth()->user()->role !== 'Admin'),
                    ]),

                Section::make('Foto & Media')
                    ->columnSpan(2)
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(fn (string $operation) => $operation === 'edit')
                    ->schema([
                        FileUpload::make('photos')
                            ->label('Foto Properti')
                            ->multiple()
                            ->disk(media_disk_name())
                            ->reorderable()
                            ->image()
                            ->directory('property/photos')
                            ->maxSize(10240) // 2MB max for images
                            ->visibility('public')
                            ->live(),

                        PrivateMediaUpload::configure(FileUpload::make('photo_shm'), 'property/shm')
                            ->label('Foto SHM')
                            ->multiple()
                            ->reorderable()
                            ->image()
                            ->maxSize(10240) // 2MB max for images
                            ->preserveFilenames(),

                        FileUpload::make('photo_denah')
                            ->label('Foto Denah')
                            ->multiple()
                            ->disk(media_disk_name())
                            ->reorderable()
                            ->image()
                            ->directory('property/denah')
                            ->maxSize(10240) // 2MB max for images
                            ->visibility('public')
                            ->preserveFilenames()
                            ->live(),

                        PrivateMediaUpload::configure(FileUpload::make('photo_zona'), 'property/zona')
                            ->label('Foto Zona Tanah (Screenshot Gistaru)')
                            ->multiple()
                            ->reorderable()
                            ->image()
                            ->maxSize(10240) // 10MB max for images
                            ->preserveFilenames(),

                        FileUpload::make('video')
                            ->label('Video')
                            ->multiple()
                            ->disk(media_disk_name())
                            ->directory('property/video')
                            ->maxSize(102400) // 100MB max for videos
                            ->acceptedFileTypes(['video/*'])
                            ->visibility('public'),
                    ]),

                Section::make('Harga & Kategori')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([

                        ToggleButtons::make('harga_per')
                            ->label('Harga Per')
                            ->options(\App\Models\Property::getHargaPerOptions())
                            ->default(\App\Models\Property::HARGAPER_ARE)
                            ->required()
                            ->inline()
                            ->columnSpan(2)
                            ->grouped(),

                        TextInput::make('harga_nett')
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
                            }),

                        Toggle::make('hide_price')
                            ->label('Sembunyikan harga di publik & sosmed')
                            ->default(false)
                            ->helperText('Harga tetap tersimpan untuk internal. Halaman publik, caption, dan video otomatis tidak menampilkan harga. Periksa juga harga yang sudah tertulis pada foto/video asli. Posting lama tidak diubah.'),

                        TextInput::make('harga_jual')
                            ->label('Harga Jual')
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
                            }),
                        TextInput::make('komisi')
                            ->label('Komisi (misal: 5% atau 5% bagi 2)'),
                        Select::make('category_id')
                            ->relationship('category', 'name')
                            ->getOptionLabelFromRecordUsing(fn (PropertyCategory $record) => $record->full_path)
                            ->searchable()
                            ->preload()
                            ->required()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, callable $set) {
                                        $set('slug', \Illuminate\Support\Str::slug($state));
                                    }),
                                TextInput::make('slug')
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),
                                Select::make('parent_id')
                                    ->label('Parent Category')
                                    ->options(
                                        PropertyCategory::with('parent')
                                            ->get()
                                            ->mapWithKeys(fn (PropertyCategory $category) => [
                                                $category->id => $category->full_path
                                            ])
                                    )
                                    ->searchable()
                                    ->preload(),
                            ])
                            ->label('Kategori Properti'),
                            
                        Select::make('location_id')
                            ->relationship('location', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Location $record) => $record->full_path)
                            ->searchable(['name', 'full_path'])
                            ->preload()
                            ->required()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255),
                                Select::make('parent_id')
                                    ->label('Parent Location')
                                    ->options(
                                        Location::with('parent')
                                            ->get()
                                            ->mapWithKeys(fn (Location $location) => [
                                                $location->id => $location->full_path
                                            ])
                                    )
                                    ->searchable()
                                    ->preload(),
                            ])
                            ->label('Lokasi'),

                        Textarea::make('note_lokasi')
                            ->label('Catatan Lokasi')
                            ->placeholder('Contoh: Samping rumah nang konci'),
                    ]),

                Section::make('Spesifikasi Tanah & Rumah')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextInput::make('luas_tanah')
                            ->numeric()
                            ->label('Luas Tanah')
                            ->suffix('m²')
                            ->reactive()
                            ->helperText(function ($state) {
                                if (empty($state)) return '';
                                
                                $value = (int) $state;
                                $formatted = '';

                                if ($value >= 10000) {
                                    $hektar = $value / 10000;
                                    $formatted = number_format($hektar, 2, ',', '.');
                                    $formatted = rtrim(rtrim($formatted, '0'), ',') . ' hektar';
                                } elseif ($value >= 100) {
                                    $are = $value / 100;
                                    $formatted = number_format($are, 2, ',', '.');
                                    $formatted = rtrim(rtrim($formatted, '0'), ',') . ' are';
                                }

                                return $formatted;
                        }),
                        TextInput::make('luas_bangunan')->numeric()->label('Luas Bangunan')->suffix('m²'),
                        Select::make('hadap_ke')
                            ->label('Hadap Ke')
                            ->multiple()
                            ->options([
                                'Utara' => 'Utara',
                                'Timur Laut' => 'Timur Laut',
                                'Timur' => 'Timur',
                                'Tenggara' => 'Tenggara',
                                'Selatan' => 'Selatan',
                                'Barat Daya' => 'Barat Daya',
                                'Barat' => 'Barat',
                                'Barat Laut' => 'Barat Laut',
                            ])
                            ->helperText('Bisa pilih lebih dari satu'),
                        TextInput::make('lebar_jalan')->numeric()->label('Lebar Jalan')->suffix('m'),
                        Select::make('akses_jalan')->options(['Mobil' => 'Mobil', 'Motor' => 'Motor', 'Jalan setapak' => 'Jalan setapak']),
                        ToggleButtons::make('hook')
                            ->label('Hook')
                            ->options([
                                true => 'Hook', 
                                false => 'Bukan Hook',
                                null => 'Belum Tahu'
                            ])
                            ->inline()
                            ->nullable()
                            ->grouped(),
                        TextInput::make('lebar_depan')->numeric()->suffix('m'),
                        TextInput::make('panjang')->numeric()->suffix('m'),
                        TextInput::make('jumlah_kamar')->numeric(),
                        TextInput::make('jumlah_kamar_mandi')->numeric(),
                        TextInput::make('daya_listrik')->suffix('VA'),
                        ToggleButtons::make('air')
                            ->label('Sumber Air')
                            ->options([
                                'PDAM' => 'PDAM', 
                                'Air Sumur' => 'Air Sumur',
                                null => 'Belum Tahu'
                            ])
                            ->inline()
                            ->nullable()
                            ->grouped(),
                        TextInput::make('jumlah_lantai')->numeric(),
                        TextInput::make('carport')->numeric()->label('Carport (jumlah mobil)'),
                    ]),

                Section::make('Selling Points & Benefit')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        Repeater::make('selling_points')
                            ->label('Selling Points')
                            ->simple(TextInput::make('value')->label('Point')->helperText('Contoh: 2 menit dari Stadion Dipta')),
                        
                        Repeater::make('benefit_tambahan')
                            ->label('Benefit Tambahan')
                            ->simple(TextInput::make('value')->label('Benefit')->helperText('Contoh: Gratis AC')),
                    ]),

                Section::make('Detail Lainnya')
                    ->columnSpan(2)
                    ->schema([
                        Textarea::make('detail_lainnya'),
                        Textarea::make('private_details')
                            ->label('Private Details')
                            ->helperText('Detail ini tidak akan ditampilkan di halaman publik'),
                        TextInput::make('link_gdrive')
                            ->label('Google Drive Link'),
                        TextInput::make('link_gmaps')
                            ->label('Google Maps Link (Titik Asli)')
                            ->visible(fn () => auth()->user()->role !== 'Promotor'),
                        TextInput::make('link_gmaps_share')
                            ->label('Titik Lokasi untuk Dibagikan ke Buyer')
                            ->url()
                            ->different('link_gmaps')
                            ->maxLength(2048)
                            ->helperText('Gunakan titik temu yang aman untuk dibagikan; jangan gunakan titik lokasi asli properti.')
                            ->visible(fn () => auth()->user()->role !== 'Promotor'),
                        ToggleButtons::make('status')
                            ->label('Status')
                            ->options(function (?\App\Models\Property $record) {
                                $isAdmin = auth()->user()?->role === 'Admin';
                                $verified = $record?->isVerified() ?? false;

                                $all = [
                                    'Draft' => 'Draft',
                                    'Published' => 'Published',
                                    'Sold' => 'Sold',
                                    'Cancel' => 'Cancel',
                                    'Expired' => 'Expired',
                                ];

                                if ($isAdmin || $verified) {
                                    return $all;
                                }

                                // Non-admin on an unverified property can only keep
                                // it in Draft until an Admin verifies it.
                                return ['Draft' => 'Draft'];
                            })
                            ->helperText(function (?\App\Models\Property $record) {
                                $isAdmin = auth()->user()?->role === 'Admin';
                                $verified = $record?->isVerified() ?? false;

                                if (! $isAdmin && ! $verified) {
                                    return 'Properti ini menunggu verifikasi Admin sebelum dapat dipublikasikan.';
                                }

                                return null;
                            })
                            ->default('Draft')
                            ->inline()
                            ->grouped(),

                        ToggleButtons::make('priority')
                            ->label('Prioritas')
                            ->options(\App\Models\Property::getPriorityOptions())
                            ->inline()
                            ->grouped()
                            ->nullable()
                            ->helperText('Tandai prioritas tampilan / endorsement properti.'),

                        Toggle::make('posted_on_rumah123')
                            ->label('Sudah Diposting di Rumah123')
                            // The bound accessor is not in $appends, so Filament's edit-page
                            // hydration never sees it; hydrate the toggle straight from the
                            // timestamp so an already-posted property loads as ON (otherwise
                            // a no-op save would null posted_on_rumah123_at).
                            ->formatStateUsing(fn (?\App\Models\Property $record): bool => $record?->posted_on_rumah123_at !== null)
                            ->helperText('Tandai jika properti ini sudah Anda unggah ke rumah123.com (manual / via Mass Upload). Properti yang sudah dicentang tidak akan ikut diekspor lagi.'),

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
                            ->searchable()
                            ->allowHtml()
                            ->createOptionUsing(fn (array $data): string => $data['name']),

                        TextInput::make('titik_koordinat')
                            ->label('Titik Koordinat')
                            ->placeholder('Contoh: -8.123456, 115.123456')
                            ->visible(fn () => auth()->user()->role !== 'Promotor'),

                        ToggleButtons::make('pajak')
                            ->label('Pajak')
                            ->options([
                                'Masing masing' => 'Masing masing',
                                'Free pajak' => 'Free pajak',
                                null => 'Belum Tahu'
                            ])
                            ->default('Masing masing')
                            ->inline()
                            ->grouped(),
                    ]),

                Section::make('Orang Terkait')
                    ->columnSpan(2)
                    ->schema([
                        Select::make('people')
                            ->label('Orang Terkait')
                            ->relationship(
                                'people',
                                'name',
                                fn ($query) => $query->where('category', '!=', 'Buyer')
                            )->getOptionLabelFromRecordUsing(fn (People $record) => "{$record->name} ({$record->category})")
                            ->multiple()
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

                                ToggleButtons::make('category')
                                    ->label('Kategori')
                                    ->options([
                                        'Broker' => 'Broker',
                                        'Developer' => 'Developer',
                                        'Bank' => 'Bank',
                                        'Owner' => 'Owner',
                                    ])
                                    ->default('Owner')
                                    ->required()
                                    ->inline()
                                    ->grouped(),

                                Textarea::make('note')
                                    ->label('Catatan')
                                    ->maxLength(500)
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
