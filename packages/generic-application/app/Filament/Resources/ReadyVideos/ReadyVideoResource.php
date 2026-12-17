<?php

namespace App\Filament\Resources\ReadyVideos;

use App\Filament\Resources\ReadyVideos\Pages\CreateReadyVideo;
use App\Filament\Resources\ReadyVideos\Pages\EditReadyVideo;
use App\Filament\Resources\ReadyVideos\Pages\ListReadyVideos;
use App\Jobs\InspectReadyVideo;
use App\Models\Property;
use App\Models\ReadyVideo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class ReadyVideoResource extends Resource
{
    protected static ?string $model = ReadyVideo::class;

    protected static ?string $navigationLabel = 'Video Siap Posting';

    protected static ?string $modelLabel = 'Video Siap Posting';

    protected static ?string $pluralModelLabel = 'Video Siap Posting';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-film';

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

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        // Filament's table actions and edit page must use the same restriction.
        if (! static::canAccess() || (int) ($record->campaigns_count ?? $record->campaigns()->count()) > 0) {
            return Response::deny();
        }

        return parent::getEditAuthorizationResponse($record);
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('campaigns')
            ->withExists(['campaigns as has_active_campaign' => fn ($query) => $query->where('status', 'active')]);
    }

    public static function preview(?ReadyVideo $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('Unggah video, lalu simpan untuk memulai validasi. Tidak ada posting saat disimpan.');
        }
        if (! $record || $record->status !== 'ready') {
            return new HtmlString(e($record?->error ?: 'Validasi belum selesai. Refresh untuk melihat hasil.'));
        }

        return new HtmlString('<video controls playsinline preload="metadata" style="max-height:65vh;max-width:100%" src="'.e(media_disk()->temporaryUrl($record->storage_key, now()->addHour())).'"></video>');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Judul internal')->required()->maxLength(255),
            // Stored-file widgets must use temporary URLs, including on private R2 buckets.
            FileUpload::make('storage_key')->label('Video final MP4')->disk(media_disk_name())->directory('ready-videos/originals')
                ->visibility('private')->acceptedFileTypes(['video/mp4'])->maxSize(102400)->required()
                ->helperText('Maksimal 100 MB, MP4 H.264/AAC, maksimal 15 menit. Upload langsung ke S3. Tidak dirender ulang. Batas channel bisa lebih kecil.'),
            FileUpload::make('thumbnail_key')->label('Thumbnail opsional')->disk(media_disk_name())->directory('ready-videos/thumbnails')
                ->visibility('private')->image()->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(5120),
            Select::make('scope')->label('Isi video')->options(['single' => 'Satu properti', 'multiple' => 'Beberapa properti', 'global' => 'Global / tanpa hubungan properti'])
                ->required()->default('single')->live()->afterStateUpdated(fn ($set) => $set('property_ids', [])),
            Select::make('property_ids')->label('Semua properti yang tampil')->multiple()->maxItems(fn ($get) => $get('scope') === 'single' ? 1 : 100)->searchable()
                ->getSearchResultsUsing(fn (string $search) => Property::where('status', 'Published')->where('title', 'like', '%'.$search.'%')->limit(30)->pluck('title', 'id')->all())
                ->getOptionLabelsUsing(fn (array $values) => Property::whereKey($values)->pluck('title', 'id')->all())
                ->visible(fn ($get) => $get('scope') !== 'global')->required(fn ($get) => $get('scope') !== 'global'),
            Toggle::make('contains_price')->label('Video/audio memuat harga')->helperText('Tidak bisa dipakai jika harga disembunyikan.'),
            Toggle::make('contains_contact')->label('Video/audio memuat nomor kontak')->helperText('Gunakan video tanpa nomor untuk distribusi beberapa agen.'),
            Textarea::make('notes')->label('Catatan konten')->maxLength(5000),
            Placeholder::make('preview')->content(fn ($record) => static::preview($record)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Video')->searchable(),
            TextColumn::make('status')->badge(), TextColumn::make('scope')->label('Hubungan'),
            TextColumn::make('media_info.duration')->label('Detik'),
            TextColumn::make('error')->label('Alasan')->limit(100)->wrap(),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->recordActions([
            EditAction::make(),
            Action::make('preview')->label('Preview')->modalContent(fn (ReadyVideo $record) => static::preview($record))->modalSubmitAction(false),
            Action::make('inspect')->label('Validasi ulang')->requiresConfirmation()->visible(fn ($record) => $record->status === 'failed')
                ->action(function ($record): void {
                    $record->update(['status' => 'validating', 'error' => null]);
                    InspectReadyVideo::dispatch($record->id)->afterCommit();
                }),
            Action::make('archive')->label('Arsipkan')->requiresConfirmation()
                ->visible(fn (ReadyVideo $record) => $record->status === 'ready' && ! $record->has_active_campaign)
                ->action(fn (ReadyVideo $record) => $record->update(['status' => 'archived'])),
            Action::make('restore')->label('Pulihkan arsip')->requiresConfirmation()
                ->visible(fn ($record) => $record->status === 'archived' && filled($record->sha256))
                ->action(fn ($record) => $record->update(['status' => 'ready'])),
        ])->poll('15s')->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListReadyVideos::route('/'), 'create' => CreateReadyVideo::route('/create'), 'edit' => EditReadyVideo::route('/{record}/edit')];
    }
}
