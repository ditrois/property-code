<?php

namespace App\Filament\Pages;

use App\Contracts\PublicMediaDefaults;
use App\Models\PublicSetting;
use App\Services\OtherProducts\OtherProductMediaResolver;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationLabel = 'Public Settings';

    protected static ?string $title = 'Public Settings';

    protected static ?string $slug = 'public-settings';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.public-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Sistem';
    }

    public function mount(): void
    {
        $files = json_decode(PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGE_FILES) ?? '[]', true);
        $json = PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGES);

        $this->form->fill([
            'jasa_kontraktor_source' => filled($files) ? 'upload' : 'url',
            'jasa_kontraktor_image_files' => is_array($files) ? $files : [],
            'jasa_kontraktor_images' => filled($json) ? $json : json_encode([
                'images' => app(PublicMediaDefaults::class)->contractorImages(),
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('jasa_kontraktor_source')
                    ->label('Sumber Gambar Jasa Kontraktor')
                    ->options(['upload' => 'Upload gambar', 'url' => 'URL gambar (JSON)'])
                    ->required()
                    ->in(['upload', 'url'])
                    ->live(),
                FileUpload::make('jasa_kontraktor_image_files')
                    ->label('Upload Gambar Jasa Kontraktor')
                    ->helperText('Upload tepat 10 foto. JPEG, PNG, atau WebP, maksimal 10 MB per foto. Foto disimpan sebagai gambar publik dan dipakai bersama oleh semua akun Buffer Jasa Kontraktor. Menyimpan tidak menjalankan posting.')
                    ->multiple()
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->disk(media_disk_name())
                    ->directory('jasa-kontraktor')
                    ->visibility('public')
                    ->reorderable()
                    ->minFiles(OtherProductMediaResolver::JASA_KONTRAKTOR_IMAGE_COUNT)
                    ->maxFiles(OtherProductMediaResolver::JASA_KONTRAKTOR_IMAGE_COUNT)
                    ->maxSize(10240)
                    ->preventFilePathTampering(allowFilePathUsing: function (string $file): bool {
                        $files = json_decode(PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGE_FILES) ?? '[]', true);

                        return is_array($files) && in_array($file, $files, true);
                    })
                    ->required(fn (Get $get): bool => $get('jasa_kontraktor_source') === 'upload')
                    ->visible(fn (Get $get): bool => $get('jasa_kontraktor_source') === 'upload'),
                Textarea::make('jasa_kontraktor_images')
                    ->label('Gambar Jasa Kontraktor (JSON)')
                    ->required(fn (Get $get): bool => $get('jasa_kontraktor_source') === 'url')
                    ->visible(fn (Get $get): bool => $get('jasa_kontraktor_source') === 'url')
                    ->rows(16)
                    ->helperText('Dipakai oleh semua akun Buffer yang mengaktifkan Jasa Kontraktor. JSON harus berisi tepat 10 URL gambar publik yang unik pada key "images". Pilihan awal hanya tersedia jika dikonfigurasi; tetap perlu Simpan untuk menggunakannya.')
                    ->rules([
                        fn () => function (string $attribute, $value, \Closure $fail) {
                            if (count(app(OtherProductMediaResolver::class)->jasaKontraktorImages((string) $value)) !== OtherProductMediaResolver::JASA_KONTRAKTOR_IMAGE_COUNT) {
                                $fail('JSON harus berisi tepat 10 URL gambar HTTP(S) yang unik pada key "images".');
                            }
                        },
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $files = $state['jasa_kontraktor_source'] === 'upload'
            ? array_values($state['jasa_kontraktor_image_files'])
            : [];
        $json = $state['jasa_kontraktor_source'] === 'upload'
            ? json_encode(['images' => array_map(fn (string $file): string => media_url($file), $files)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            : $state['jasa_kontraktor_images'];

        if (count(app(OtherProductMediaResolver::class)->jasaKontraktorImages($json)) !== OtherProductMediaResolver::JASA_KONTRAKTOR_IMAGE_COUNT) {
            throw ValidationException::withMessages([
                'data.jasa_kontraktor_image_files' => 'Gambar harus menghasilkan tepat 10 URL publik yang unik. Periksa konfigurasi penyimpanan.',
            ]);
        }

        DB::transaction(function () use ($json, $files): void {
            PublicSetting::put(PublicSetting::JASA_KONTRAKTOR_IMAGES, $json);
            PublicSetting::put(PublicSetting::JASA_KONTRAKTOR_IMAGE_FILES, $files === [] ? null : json_encode($files, JSON_THROW_ON_ERROR));
        });

        Notification::make()
            ->title('Public settings tersimpan')
            ->body('Gambar tersimpan untuk semua akun Buffer Jasa Kontraktor. Tidak ada posting yang dijalankan dari halaman ini.')
            ->success()
            ->send();
    }
}
