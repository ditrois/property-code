<?php

namespace App\Filament\Resources\ReadyVideoCampaigns;

use App\Filament\Resources\ReadyVideoCampaigns\Pages\CreateReadyVideoCampaign;
use App\Filament\Resources\ReadyVideoCampaigns\Pages\EditReadyVideoCampaign;
use App\Filament\Resources\ReadyVideoCampaigns\Pages\ListReadyVideoCampaigns;
use App\Filament\Resources\ReadyVideos\ReadyVideoResource;
use App\Models\BufferAccount;
use App\Models\ReadyVideo;
use App\Models\ReadyVideoCampaign;
use App\Services\ReadyVideos\VideoCampaigns;
use App\Services\ReadyVideos\VideoEligibility;
use App\Services\ReadyVideos\VideoSchedule;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class ReadyVideoCampaignResource extends Resource
{
    protected static ?string $model = ReadyVideoCampaign::class;

    protected static ?string $navigationLabel = 'Kampanye Video';

    protected static ?string $modelLabel = 'Kampanye Video';

    protected static ?string $pluralModelLabel = 'Kampanye Video';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit($record): bool
    {
        return static::canAccess() && in_array($record->status, ['draft', 'paused', 'held'], true);
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('video');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Nama kampanye')->required()->maxLength(255),
            Select::make('ready_video_id')->label('Video final')->searchable()->required()->live()
                ->getSearchResultsUsing(fn (string $search) => ReadyVideo::where('status', 'ready')->where('title', 'like', '%'.$search.'%')->latest()->limit(30)->pluck('title', 'id')->all())
                ->getOptionLabelUsing(fn ($value) => ReadyVideo::find($value)?->title),
            Placeholder::make('preview')->content(fn ($get) => ReadyVideoResource::preview(ReadyVideo::find($get('ready_video_id')))),
            Textarea::make('caption')->required()->maxLength(10000)->rows(5)->helperText('Placeholder: {whatsapp} dan {property_url} (hanya satu properti). Tidak mengubah teks/audio di video.'),
            Repeater::make('targets')->label('Akun dan channel tujuan')->schema([
                Select::make('buffer_account_id')->label('Akun Buffer')->options(fn () => BufferAccount::active()->get()
                    ->filter(fn ($a) => app(VideoEligibility::class)->regularAccount($a))->pluck('name', 'id'))
                    ->required()->live()->afterStateUpdated(fn ($set) => $set('channel_id', null)),
                Select::make('channel_id')->label('Channel')->options(function ($get) {
                    $account = BufferAccount::find($get('buffer_account_id'));
                    if (! $account) {
                        return [];
                    }
                    try {
                        return collect(app(VideoEligibility::class)->channels($account))
                            ->filter(fn ($ch) => in_array($ch['id'], $account->getSelectedChannelIds(), true))
                            ->mapWithKeys(fn ($ch) => [$ch['id'] => ucfirst($ch['service']).' — '.($ch['displayName'] ?: $ch['name']).(($ch['isDisconnected'] ?? false) ? ' (terputus)' : '')])->all();
                    } catch (\Throwable) {
                        return [];
                    }
                })->required(),
                Textarea::make('caption')->label('Caption khusus (opsional)')->maxLength(10000),
            ])->minItems(1)->maxItems(30)->required()->columnSpanFull()
                ->helperText('Pilih semua menambahkan channel aktif yang sudah dipilih pada akun Buffer reguler. Caption khusus tetap disimpan. Kompatibilitas video, harga dan caption tetap diperiksa saat aktivasi.')
                ->hintAction(Action::make('selectAllTargets')->label('Pilih semua akun & channel aktif')->icon('heroicon-o-check-circle')
                    ->action(function (Repeater $component): void {
                        try {
                            $targets = app(VideoEligibility::class)->allTargets($component->getRawState() ?? []);
                        } catch (\DomainException $e) {
                            Notification::make()->title('Pilihan belum diubah')->body($e->getMessage())->warning()->send();

                            return;
                        } catch (\Throwable) {
                            Notification::make()->title('Daftar channel tidak dapat dibaca')->body('Pilihan lama tetap disimpan. Coba lagi atau pilih tujuan secara manual.')->warning()->send();

                            return;
                        }
                        if ($targets === []) {
                            Notification::make()->title('Tidak ada channel aktif yang tersedia')->warning()->send();

                            return;
                        }
                        $component->rawState($targets);
                        foreach ($targets as $key => $target) {
                            $component->getChildSchema($key)->fill($target);
                        }
                        $component->callAfterStateUpdated();
                        Notification::make()->title('Tujuan dipilih; belum disimpan atau diaktifkan')->success()->send();
                    })),
            DateTimePicker::make('starts_at')->label('Tanggal/jam pertama (WITA)')->seconds(false)->required(),
            Select::make('recurrence')->label('Pengulangan')->options(['once' => 'Sekali', 'daily' => 'Setiap N hari', 'weekly' => 'Hari tertentu setiap minggu', 'monthly' => 'Bulanan'])
                ->default('once')->required()->live(),
            TextInput::make('interval_days')->label('Setiap berapa hari')->numeric()->minValue(1)->maxValue(365)->default(1)->required()
                ->visible(fn ($get) => $get('recurrence') === 'daily')->dehydratedWhenHidden(),
            CheckboxList::make('weekdays')->label('Hari mingguan')->options([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'])
                ->visible(fn ($get) => $get('recurrence') === 'weekly'),
            Select::make('month_end')->label('Jika tanggal bulanan tidak ada')->options(['skip' => 'Lewati bulan tersebut', 'last' => 'Gunakan hari terakhir bulan'])->default('skip')->required()
                ->visible(fn ($get) => $get('recurrence') === 'monthly')->dehydratedWhenHidden(),
            DateTimePicker::make('expires_at')->label('Berhenti sebelum tanggal/jam ini (WITA)')->seconds(false)->after('starts_at')
                ->helperText('Batas eksklusif. Untuk berlaku sampai 31 Desember, isi 1 Januari 00.00. Global berulang wajib diisi.'),
            TextInput::make('max_occurrences')->label('Maksimal jumlah jadwal (opsional)')->numeric()->minValue(1)->maxValue(1000),
            Placeholder::make('rules')->content('Tersimpan sebagai DRAFT. Aktivasi terpisah setelah cek konten, kontak, target dan jadwal. Sold/Cancel menghentikan kampanye; perubahan fakta menahan video. Jadwal terlewat tidak diulang. Waktu tayang platform tidak dijamin tepat pada menit target.'),
        ]);
    }

    public static function summary(ReadyVideoCampaign $record): HtmlString
    {
        $dates = app(VideoSchedule::class)->preview($record);
        $targets = '';
        foreach ($record->targets ?? [] as $target) {
            $account = BufferAccount::find($target['buffer_account_id'] ?? null);
            try {
                $caption = $account ? app(VideoEligibility::class)->caption($record, $account, $target) : 'Akun tidak tersedia';
            } catch (\Throwable $e) {
                $caption = $e->getMessage();
            }
            $targets .= '<li><strong>'.e($account?->name ?? 'Akun hilang').' — '.e($target['channel_id'] ?? '').'</strong><p style="white-space:pre-wrap">'.e($caption).'</p></li>';
        }

        return new HtmlString('<p>Konfirmasi isi video, harga, nomor kontak dan semua channel sudah sesuai. Aktivasi mengizinkan posting otomatis pada jadwal berikut (WITA), bukan sekarang.</p><ul><li>'.implode('</li><li>', array_map('e', $dates)).'</li></ul><p>Batas: '.e($record->expires_at?->format('d M Y H:i') ?? 'Status properti / jumlah jadwal').' WITA</p><ul>'.$targets.'</ul>');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable(), TextColumn::make('video.title')->label('Video'),
            TextColumn::make('status')->badge(), TextColumn::make('next_due_at')->label('Berikutnya (WITA)')->dateTime()->sortable(),
            TextColumn::make('expires_at')->label('Kedaluwarsa (WITA)')->dateTime(), TextColumn::make('reason')->label('Alasan')->limit(120)->wrap(),
        ])->filters([SelectFilter::make('status')->options(array_combine(['draft', 'active', 'paused', 'held', 'stopped', 'expired', 'completed'], ['Draft', 'Aktif', 'Jeda', 'Ditahan', 'Dihentikan', 'Kedaluwarsa', 'Selesai']))])
            ->recordActions([
                EditAction::make(),
                Action::make('previewSchedule')->label('Preview jadwal')->modalContent(fn ($record) => static::summary($record))->modalSubmitAction(false),
                Action::make('audit')->label('Riwayat perubahan')->modalContent(fn ($record) => new HtmlString('<pre style="white-space:pre-wrap">'.e(json_encode(DB::table('ready_video_audits')->where('ready_video_campaign_id', $record->id)->latest('id')->limit(100)->get()->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)).'</pre>'))->modalSubmitAction(false),
                Action::make('activate')->label('Aktifkan')->requiresConfirmation()->modalContent(fn ($record) => static::summary($record))
                    ->visible(fn ($record) => in_array($record->status, ['draft', 'paused', 'held'], true))
                    ->action(function ($record) {
                        try {
                            app(VideoCampaigns::class)->activate($record);
                            Notification::make()->title('Aktif; hanya jadwal masa depan')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Belum dapat diaktifkan')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('pause')->label('Jeda')->requiresConfirmation()->visible(fn ($record) => $record->status === 'active')
                    ->action(fn ($record) => app(VideoCampaigns::class)->halt($record, 'paused', 'Dijeda admin; tidak ada replay saat resume.')),
                Action::make('stop')->label('Hentikan')->requiresConfirmation()->visible(fn ($record) => ! in_array($record->status, ['stopped', 'expired', 'completed'], true))
                    ->action(fn ($record) => app(VideoCampaigns::class)->halt($record, 'stopped', 'Dihentikan admin. File dan riwayat tetap disimpan.')),
            ])->poll('30s')->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListReadyVideoCampaigns::route('/'), 'create' => CreateReadyVideoCampaign::route('/create'), 'edit' => EditReadyVideoCampaign::route('/{record}/edit')];
    }
}
