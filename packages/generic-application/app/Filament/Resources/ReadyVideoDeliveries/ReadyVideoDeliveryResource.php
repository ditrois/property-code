<?php

namespace App\Filament\Resources\ReadyVideoDeliveries;

use App\Filament\Resources\ReadyVideoDeliveries\Pages\ListReadyVideoDeliveries;
use App\Models\ReadyVideoDelivery;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReadyVideoDeliveryResource extends Resource
{
    protected static ?string $model = ReadyVideoDelivery::class;

    protected static ?string $navigationLabel = 'Riwayat Video Siap Posting';

    protected static ?string $pluralModelLabel = 'Riwayat Video Siap Posting';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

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
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['campaign', 'account']);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('campaign.title')->label('Kampanye')->searchable(), TextColumn::make('account.name')->label('Akun'),
            TextColumn::make('channel_service')->label('Platform'), TextColumn::make('channel_id')->label('Channel ID'),
            TextColumn::make('due_at')->label('Target (WITA)')->dateTime()->sortable(), TextColumn::make('status')->badge(),
            TextColumn::make('buffer_post_id')->label('ID Buffer')->url(fn ($record) => $record->buffer_post_id ? 'https://buffer.fixture.invalid/posts/'.rawurlencode($record->buffer_post_id) : null)->openUrlInNewTab(),
            TextColumn::make('published_at')->label('Tayang')->dateTime(), TextColumn::make('external_url')->label('Link tayang')->url(fn ($state) => $state)->openUrlInNewTab()->limit(30),
            TextColumn::make('reason')->label('Alasan')->wrap()->limit(160),
        ])->filters([SelectFilter::make('status')->options(array_combine(['scheduled', 'processing', 'submitting', 'accepted', 'published', 'held', 'uncertain', 'missed', 'canceled'], ['Terjadwal', 'Memeriksa', 'Mengirim', 'Diterima Buffer', 'Tayang', 'Ditahan', 'Belum pasti', 'Terlewat', 'Dibatalkan']))])
            ->recordActions([
                Action::make('details')->label('Caption & hasil')->modalDescription(fn ($record) => $record->caption."\n\n".$record->reason)->modalSubmitAction(false),
                Action::make('resolve')->label('Verifikasi manual')->requiresConfirmation()
                    ->visible(fn ($record) => $record->status === 'uncertain')
                    ->schema([TextInput::make('published_url')->label('Link posting jika sudah tayang')->url()->startsWith('https://')->maxLength(2000),
                        Textarea::make('evidence')->label('Hasil pemeriksaan di platform (wajib)')->required()->minLength(10)->maxLength(2000)])
                    ->modalDescription('Isi link jika sudah tayang. Jika tidak, jelaskan bukti bahwa tidak ada posting. Ini tidak mengirim ulang atau mengubah jadwal lampau.')
                    ->action(function (ReadyVideoDelivery $record, array $data): void {
                        $record->refresh();
                        if ($record->status !== 'uncertain') {
                            return;
                        }
                        $published = filled($data['published_url'] ?? null);
                        if (! $published && $record->started_at?->gt(now()->subMinutes(15))) {
                            Notification::make()->title('Tunggu sebelum menyatakan tidak tayang')->body('Pengiriman masih dapat diproses Buffer. Tunggu sedikitnya 15 menit dan periksa tujuan serta antrean.')->warning()->send();

                            return;
                        }
                        if (! $published && $record->buffer_post_id) {
                            try {
                                $post = app(BufferService::class)->getPost($record->account, $record->buffer_post_id);
                                if (($post['channelId'] ?? null) !== $record->channel_id || ! in_array($post['status'] ?? '', ['error', 'failed'], true)) {
                                    throw new \DomainException('Buffer belum membuktikan bahwa pekerjaan ini berhenti. Jangan tandai tidak tayang saat masih antre/terkirim.');
                                }
                            } catch (\Throwable $e) {
                                Notification::make()->title('Hold tetap dipertahankan')->body($e->getMessage())->warning()->send();

                                return;
                            }
                        }
                        DB::transaction(function () use ($record, $data, $published): void {
                            $locked = ReadyVideoDelivery::lockForUpdate()->findOrFail($record->id);
                            if ($locked->status !== 'uncertain') {
                                return;
                            }
                            $locked->update(['status' => $published ? 'published' : 'canceled', 'external_url' => ($data['published_url'] ?? null) ?: null,
                                'published_at' => $published ? now() : null, 'reason' => $data['evidence']]);
                            $locked->campaign->audit('manual_delivery_resolution', ['delivery_id' => $locked->id, 'status' => $locked->status, 'evidence' => $data['evidence'], 'url' => $data['published_url'] ?? null]);
                        });
                    }),
            ])->poll('30s')->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListReadyVideoDeliveries::route('/')];
    }
}
