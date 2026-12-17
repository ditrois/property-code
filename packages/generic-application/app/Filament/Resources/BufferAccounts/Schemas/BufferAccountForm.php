<?php

namespace App\Filament\Resources\BufferAccounts\Schemas;

use App\Models\Audio;
use App\Models\BufferAccount;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Services\BufferVideoReference;
use App\BuildSafe\FixtureProductLabels as OtherProductContentBuilder;
use App\Services\OtherProducts\OtherProductMediaResolver;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

class BufferAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kredensial Buffer')
                ->description('Setiap user input personal key Buffer-nya sendiri. Token disimpan terenkripsi.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Nama')
                        ->required()
                        ->placeholder('Synthetic Buffer Account')
                        ->helperText('Beri nama "'.BufferAccount::SERATUS_ART_NAME.'" agar akun ini posting dari katalog produk Seratus Art (bukan dari listing properti).'),

                    Select::make('user_id')
                        ->label('User Terkait')
                        ->relationship('user', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->default(fn () => auth()->id())
                        ->helperText('User yang dipakai sebagai created_by di Social Media Post yang otomatis terbuat setiap kali Buffer berhasil post.'),

                    TextInput::make('access_token')
                        ->label('Buffer Personal Key')
                        ->required(fn ($record) => $record === null) // required on create, optional on edit
                        ->password()
                        ->revealable()
                        // Drop the field from the save payload when left blank
                        // on edit — preserves the existing encrypted token
                        // instead of overwriting it with "".
                        ->dehydrated(fn ($state) => filled($state))
                        ->helperText(fn ($record) => $record
                            ? 'Kosongkan kalau tidak ingin mengubah token. Buat key baru di https://publish.buffer.com/settings/api?tab=personal-keys.'
                            : 'Buat personal key di https://publish.buffer.com/settings/api?tab=personal-keys (bukan App Clients — itu untuk OAuth).')
                        ->hintAction(
                            Action::make('testConnection')
                                ->label('Tes Koneksi')
                                ->icon('heroicon-o-signal')
                                ->action(function ($state, $set, $get) {
                                    if (! is_string($state) || $state === '') {
                                        Notification::make()
                                            ->danger()
                                            ->title('Isi personal key dulu')
                                            ->send();

                                        return;
                                    }
                                    try {
                                        $temp = new BufferAccount(['access_token' => $state]);
                                        $auth = app(BufferService::class)->authenticate($temp);
                                        // Cache the org id back into the form so the
                                        // channels dropdown can resolve without a
                                        // second auth round-trip after save.
                                        $set('organization_id', $auth['organization_id']);
                                        Notification::make()
                                            ->success()
                                            ->title('Terhubung ke Buffer')
                                            ->body(sprintf(
                                                'Org: %s · %s. Simpan dulu untuk memilih channel.',
                                                $auth['organization_name'] ?? '(tanpa nama)',
                                                $auth['email'] ?? '(tanpa email)',
                                            ))
                                            ->send();
                                    } catch (\Throwable $e) {
                                        Notification::make()
                                            ->danger()
                                            ->title('Koneksi Buffer gagal')
                                            ->body($e->getMessage())
                                            ->send();
                                    }
                                })
                        )
                        ->columnSpanFull(),

                    TextInput::make('organization_id')
                        ->label('Organization ID')
                        ->disabled()
                        ->dehydrated()
                        ->helperText('Diisi otomatis setelah Tes Koneksi sukses.')
                        ->columnSpanFull(),
                ]),

            Section::make('Channel Buffer')
                ->description('Pilih channel yang akan dipakai untuk auto-post. Daftar diambil langsung dari Buffer.')
                ->schema([
                    Select::make('channel_ids')
                        ->label('Channel Aktif')
                        ->multiple()
                        ->options(function ($record) {
                            if (! $record instanceof BufferAccount) {
                                return [];
                            }
                            // Cache the channel list per account for 1 hour so
                            // every form render doesn't burn a Buffer API call.
                            // The free tier is 100 req/24h — a busy admin can
                            // exhaust it just by refreshing this page.
                            $channels = Cache::get(
                                'buffer_channels:'.$record->id,
                            );
                            if ($channels === null) {
                                try {
                                    $channels = app(BufferService::class)->listChannels($record);
                                    Cache::put(
                                        'buffer_channels:'.$record->id,
                                        $channels,
                                        3600,
                                    );
                                } catch (\Throwable $e) {
                                    return [];
                                }
                            }
                            $options = [];
                            foreach ($channels as $ch) {
                                $id = $ch['id'];
                                $service = $ch['service'] ?: 'unknown';
                                $label = $ch['displayName'] ?: $ch['name'] ?: $id;
                                $marker = $ch['isDisconnected'] ? ' (disconnected)' : '';
                                $options[$id] = ucfirst($service).' — '.$label.$marker;
                            }

                            return $options;
                        })
                        ->hintAction(
                            Action::make('refreshChannels')
                                ->label('Refresh dari Buffer')
                                ->icon('heroicon-o-arrow-path')
                                ->action(function ($record) {
                                    if (! $record instanceof BufferAccount) {
                                        return;
                                    }
                                    Cache::forget('buffer_channels:'.$record->id);
                                    Notification::make()
                                        ->success()
                                        ->title('Cache channel di-clear')
                                        ->body('Klik Save / refresh halaman untuk fetch ulang dari Buffer.')
                                        ->send();
                                })
                        )
                        ->helperText(fn ($record) => $record
                            ? 'Daftar di-cache 1 jam supaya hemat kuota Buffer (100 req/hari di free tier). Klik "Refresh dari Buffer" kalau channel baru tidak muncul.'
                            : 'Simpan dulu, lalu edit untuk memilih channel.')
                        ->columnSpanFull(),
                ])
                ->visible(fn ($record) => $record !== null),

            Section::make('Overlay Video')
                ->description('Teks tambahan yang dirender di video reel auto-post.')
                ->columns(2)
                ->schema([
                    TextInput::make('whatsapp_number')
                        ->label('Nomor WhatsApp')
                        ->placeholder('+62 812-3456-7890')
                        ->maxLength(64)
                        ->helperText('Muncul di video, satu baris di bawah harga. Kosongkan untuk skip.'),

                    TextInput::make('watermark_text')
                        ->label('Watermark')
                        ->placeholder('Synthetic Brand')
                        ->maxLength(64)
                        ->helperText('Tampil di paling atas DAN paling bawah video dengan font kecil. Kosongkan untuk skip.'),

                    Toggle::make('hide_price')
                        ->label('Sembunyikan Harga')
                        ->default(false)
                        ->helperText('Kalau aktif, harga TIDAK ditampilkan — baik di video maupun caption. Sebagai gantinya caption menambahkan ajakan: Komentar "info" untuk detail lengkap & harga.')
                        ->columnSpanFull(),
                ]),

            Section::make('Musik Latar')
                ->description('Pilih kategori lagu yang dipakai sebagai background music di video reel.')
                ->schema([
                    Select::make('audio_category')
                        ->label('Kategori Audio')
                        ->options(Audio::categoryOptions())
                        ->native(false)
                        ->placeholder('All Categories')
                        ->helperText('Kosongkan ("All Categories") untuk pakai lagu aktif dari kategori mana saja.'),
                ]),

            Section::make('Produk Lain')
                ->description('Promosi sub-bisnis selain listing properti. Aktifkan, lalu Simpan — tombol "Tes — Generate" & "Post ke Buffer" untuk produk itu muncul di header (lihat tombol "Tes & Post").')
                ->schema([
                    Placeholder::make('produk_lain_info')
                        ->hiddenLabel()
                        ->content(new HtmlString(
                            '<p style="margin:0;"><strong>Jasa Pengukuran, Patok BPN, dan Jasa Kontraktor</strong> otomatis di-post sekali seminggu tanpa mengganggu posting properti. '
                            .'<strong>Sosmed Kos, Jasa Drone, dan Master CPNS</strong> memakai jadwal harian sesuai "Jumlah Posting per Hari" dan menggantikan posting properti reguler untuk akun ini. '
                            .'Hanya satu mode harian yang dapat aktif. <strong>Loker Gianyar</strong> membuat video 60 detik dari semua gambar dan memakai detail dari API sebagai caption, menggantikan semua konten lain untuk akun ini.</p>',
                        ))
                        ->columnSpanFull(),

                    Toggle::make('promote_loker_gianyar')
                        ->label('Loker Gianyar — hanya lowongan')
                        ->default(false)
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state) {
                                foreach (['promote_sosmed_kos', 'promote_jasa_drone', 'promote_master_cpns', 'promote_lelang',
                                    'promote_jasa_pengukuran', 'promote_patok_bpn', 'promote_jasa_kontraktor'] as $flag) {
                                    $set($flag, false);
                                }
                            }
                        })
                        ->helperText('Pakai jadwal Jumlah Posting per Hari. Semua gambar dari API /api/v1/loker-gianyar-listings digabung berurutan menjadi video 60 detik, dengan waktu tampil merata. Jika hanya 1 gambar, tampil selama 60 detik. Detail menjadi caption. Hanya lowongan berumur kurang dari 60 hari, tanpa properti/promosi lain atau fallback bila kosong. Pilih channel yang mendukung video.'),

                    Toggle::make('promote_jasa_pengukuran')
                        ->disabled(fn ($get) => (bool) $get('promote_loker_gianyar'))
                        ->label('Jasa Pengukuran Ulang Tanah')
                        ->default(false)
                        ->helperText('Video pakai 5 foto dari properti Published kategori Tanah/Kavlingan + nomor WhatsApp akun ini. Auto-post sekali seminggu (hari & jam diacak).'),

                    Toggle::make('promote_patok_bpn')
                        ->disabled(fn ($get) => (bool) $get('promote_loker_gianyar'))
                        ->label('Jual Patok Tanah BPN')
                        ->default(false)
                        ->helperText('Video pakai media di public/products/patok (urutan diacak tiap generate) + nomor WhatsApp akun ini. Auto-post sekali seminggu (hari & jam diacak).'),

                    Toggle::make('promote_jasa_kontraktor')
                        ->disabled(fn ($get) => (bool) $get('promote_loker_gianyar'))
                        ->label('Jasa Kontraktor')
                        ->default(false)
                        ->helperText('Video memakai 10 gambar global dari Sistem → Public Settings (urutan diacak tiap generate) + nomor WhatsApp akun ini. Auto-post sekali seminggu (hari & jam diacak).'),

                    Toggle::make('promote_sosmed_kos')
                        ->label('Sosmed Kos')
                        ->default(false)
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state) {
                                $set('promote_loker_gianyar', false);
                                $set('promote_jasa_drone', false);
                                $set('promote_master_cpns', false);
                                $set('promote_lelang', false);
                            }
                        })
                        ->helperText('Auto-post SETIAP HARI (pakai jadwal "Jumlah Posting per Hari" di bawah). Tiap post dipilih SATU kos acak dari JSON beserta foto-fotonya (urutan diacak). PENTING: kalau aktif, akun ini BERHENTI posting listing properti reguler — diganti posting kos.'),

                    Textarea::make('sosmed_kos_json')
                        ->label('Data Foto Kos (JSON)')
                        ->visible(fn ($get) => (bool) $get('promote_sosmed_kos'))
                        ->required(fn ($get) => (bool) $get('promote_sosmed_kos'))
                        ->rows(12)
                        ->columnSpanFull()
                        ->helperText('Tempel JSON format foto-kost-gianyar.json — objek dengan key "kos", tiap kos punya "name" dan "images" (daftar URL foto publik, mis. dari Cloudflare R2).')
                        ->rules([
                            fn () => function (string $attribute, $value, \Closure $fail) {
                                if (blank($value)) {
                                    return; // "required" rule already guards the empty case
                                }
                                $data = json_decode((string) $value, true);
                                if (! is_array($data)) {
                                    $fail('JSON tidak valid — pastikan formatnya benar.');

                                    return;
                                }
                                $kos = $data['kos'] ?? $data;
                                if (! is_array($kos) || $kos === []) {
                                    $fail('JSON harus punya key "kos" berisi minimal satu kos.');

                                    return;
                                }
                                $hasImages = false;
                                foreach ($kos as $entry) {
                                    if (is_array($entry) && ! empty($entry['images']) && is_array($entry['images'])) {
                                        $hasImages = true;
                                        break;
                                    }
                                }
                                if (! $hasImages) {
                                    $fail('Minimal satu kos harus punya daftar "images".');
                                }
                            },
                        ]),

                    Toggle::make('promote_lelang')
                        ->label('Lelang')
                        ->default(false)
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state) {
                                $set('promote_loker_gianyar', false);
                                $set('promote_sosmed_kos', false);
                                $set('promote_jasa_drone', false);
                                $set('promote_master_cpns', false);
                            }
                        })
                        ->helperText('Auto-post SETIAP HARI (pakai jadwal "Jumlah Posting per Hari" di bawah). Tiap post memilih satu lot lelang aktif — yang tanggal lelangnya paling dekat lebih dulu — dan membuat reel dari foto-fotonya. Harga yang tampil adalah harga limit. PENTING: kalau aktif, akun ini BERHENTI posting listing properti reguler — diganti posting lelang.'),

                    Toggle::make('promote_jasa_drone')
                        ->label('Jasa Drone')
                        ->default(false)
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state) {
                                $set('promote_loker_gianyar', false);
                                $set('promote_sosmed_kos', false);
                                $set('promote_master_cpns', false);
                                $set('promote_lelang', false);
                            }
                        })
                        ->helperText('Auto-post SETIAP HARI (pakai jadwal "Jumlah Posting per Hari" di bawah). Tiap post menggabungkan hingga 2 video portrait + 5 foto drone acak menjadi reel 60 detik dengan teks promosi. PENTING: kalau aktif, akun ini BERHENTI posting listing properti reguler — diganti posting Jasa Drone.'),

                    Textarea::make('jasa_drone_json')
                        ->label('Video Jasa Drone (JSON)')
                        ->visible(fn ($get) => (bool) $get('promote_jasa_drone'))
                        ->required(fn ($get) => (bool) $get('promote_jasa_drone'))
                        ->rows(12)
                        ->columnSpanFull()
                        ->helperText('Tempel JSON dengan key "videos" berisi daftar URL video MP4 publik, misalnya {"videos":["https://.../01.mp4"]}. Metadata lain di JSON boleh tetap ada.')
                        ->rules([
                            fn () => function (string $attribute, $value, \Closure $fail) {
                                if (blank($value)) {
                                    return;
                                }

                                if (! app(OtherProductMediaResolver::class)->jasaDroneVideo((string) $value)) {
                                    $fail('JSON tidak valid atau tidak berisi minimal satu URL video HTTP(S) pada key "videos".');
                                }
                            },
                        ]),

                    Toggle::make('promote_master_cpns')
                        ->label('Master CPNS')
                        ->default(false)
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state) {
                                $set('promote_loker_gianyar', false);
                                $set('promote_sosmed_kos', false);
                                $set('promote_jasa_drone', false);
                                $set('promote_lelang', false);
                            }
                        })
                        ->helperText('Auto-post SETIAP HARI sesuai "Jumlah Posting per Hari". Setiap post memilih tepat 1 gambar acak dari JSON dan mengirim gambar asli tanpa video atau overlay teks. Akun berhenti posting listing properti reguler selama mode ini aktif.'),

                    Textarea::make('master_cpns_json')
                        ->label('Gambar Master CPNS (JSON)')
                        ->visible(fn ($get) => (bool) $get('promote_master_cpns'))
                        ->required(fn ($get) => (bool) $get('promote_master_cpns'))
                        ->rows(12)
                        ->columnSpanFull()
                        ->helperText('Tempel manifest JSON gambar publik. Mendukung key "images" berisi objek dengan "public_url", daftar URL gambar, atau key "links".')
                        ->rules([
                            fn () => function (string $attribute, $value, \Closure $fail) {
                                if (blank($value)) {
                                    return;
                                }

                                if (! app(OtherProductMediaResolver::class)->masterCpnsImage((string) $value)) {
                                    $fail('JSON tidak valid atau tidak berisi minimal satu URL gambar HTTP(S).');
                                }
                            },
                        ]),
                ])
                ->columns(2),

            Section::make('Auto-Posting')
                ->description('Atur seberapa sering Buffer auto-post di-trigger untuk akun ini.')
                ->columns(2)
                ->schema([
                    TextInput::make('posts_per_day')
                        ->label('Jumlah Posting per Hari')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(50)
                        ->default(3)
                        ->required()
                        ->helperText('Slot waktu di-randomize setiap hari di rentang 07:00–22:00 WITA. Batas per properti per akun: High maks. 2 kali/7 hari, Medium 1 kali/1 bulan, Low 1 kali/3 bulan (bergulir). Paid Endorse tetap 3 kali/7 hari. Slot tidak memaksa repost jika batas tercapai.'),

                    Toggle::make('is_active')
                        ->label('Aktifkan Auto-Posting')
                        ->default(false)
                        ->helperText('Kalau dimatikan, hanya tombol Tes yang masih bekerja.'),
                ]),

            Section::make('Status Tes Posting')
                ->description('Status bertahap test posting. Diisi otomatis oleh job background.')
                ->visible(fn ($record) => $record instanceof BufferAccount
                    && $record->test_status !== BufferAccount::TEST_STATUS_IDLE)
                ->schema([
                    Placeholder::make('test_status_display')
                        ->label('Status')
                        ->content(fn ($record) => match ($record?->test_status) {
                            BufferAccount::TEST_STATUS_GENERATING => '⏳ Sedang menyiapkan media',
                            BufferAccount::TEST_STATUS_READY => '✅ Media siap — klik "Post ke Buffer"',
                            BufferAccount::TEST_STATUS_FAILED => '❌ Gagal menyiapkan media',
                            BufferAccount::TEST_STATUS_LOKER_SUBMITTED => 'Dikirim / hasil perlu diperiksa di Buffer',
                            default => $record?->test_status,
                        }),
                    Placeholder::make('test_product_kind_display')
                        ->label('Produk')
                        ->visible(fn ($record) => filled($record?->test_product_kind))
                        ->content(fn ($record) => OtherProductContentBuilder::label($record?->test_product_kind ?? '')),
                    Placeholder::make('test_property_display')
                        ->visible(fn ($record) => $record instanceof BufferAccount && $record->test_product_kind !== BufferAccount::PRODUCT_LOKER_GIANYAR)
                        ->label(fn ($record) => filled($record?->test_product_kind) ? 'Sumber Foto' : 'Properti')
                        ->content(fn ($record) => $record?->testProperty?->title ?? '-'),
                    Placeholder::make('test_loker_display')
                        ->label('Lowongan')
                        ->visible(fn ($record) => $record?->test_product_kind === BufferAccount::PRODUCT_LOKER_GIANYAR)
                        ->content(fn ($record) => '#'.($record->test_loker_preview['listing_id'] ?? '-')),
                    Placeholder::make('test_caption_display')
                        ->label('Caption')
                        ->visible(fn ($record) => $record?->test_status === BufferAccount::TEST_STATUS_READY
                            && filled($record->test_caption))
                        ->content(fn ($record) => new HtmlString(
                            // Preserve newlines from the multi-line caption
                            // (title / price / URL) without letting raw HTML through.
                            '<pre style="white-space: pre-wrap; font-family: inherit; margin: 0;">'
                            .e($record->test_caption)
                            .'</pre>',
                        )),
                    Placeholder::make('test_video_preview')
                        ->label('Preview Video')
                        ->visible(fn ($record) => $record?->test_status === BufferAccount::TEST_STATUS_READY
                            && filled($record->test_video_s3_key))
                        ->content(function ($record) {
                            // If S3 is briefly unreachable (test runs without
                            // AWS creds, network blip, etc.), still render the
                            // form — just show a fallback line instead of
                            // breaking the entire page.
                            try {
                                $url = BufferVideoReference::previewUrl($record->test_video_s3_key);
                            } catch (\Throwable $e) {
                                return 'Tidak bisa load preview ('.e($e->getMessage()).')';
                            }

                            // 720×1280 vertical reel — scale down to 240×427 so it fits
                            // alongside the form fields without dominating the page.
                            return new HtmlString(
                                '<video controls preload="metadata" '
                                .'style="max-width: 240px; max-height: 427px; border-radius: 8px;">'
                                .'<source src="'.e($url).'" type="video/mp4">'
                                .'Browser tidak mendukung tag video.'
                                .'</video>',
                            );
                        }),
                    Placeholder::make('test_image_preview')
                        ->label('Preview Gambar')
                        ->visible(fn ($record) => $record?->test_status === BufferAccount::TEST_STATUS_READY
                            && filled($record->test_image_url))
                        ->content(fn ($record) => new HtmlString(
                            '<img src="'.e($record->test_image_url).'" alt="Preview Master CPNS" '
                            .'style="max-width: 360px; max-height: 480px; object-fit: contain; border-radius: 8px;">',
                        )),
                    Placeholder::make('test_error_display')
                        ->label('Error')
                        ->content(fn ($record) => $record->test_error ?? '-')
                        ->visible(fn ($record) => in_array($record?->test_status, [BufferAccount::TEST_STATUS_FAILED, BufferAccount::TEST_STATUS_LOKER_SUBMITTED], true)),
                ]),
        ]);
    }
}
