<?php

namespace App\Filament\Resources\BufferPosts\Schemas;

use App\Filament\Resources\BufferPosts\Tables\BufferPostsTable;
use App\Models\BufferPost;
use App\Services\BufferCaptionBuilder;
use App\Services\BufferRateLimit;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BufferPostInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan')
                ->columns(3)
                ->schema([
                    TextEntry::make('operational_status')
                        ->label('Status')
                        ->state(fn (BufferPost $record): string => $record->operationalStatus())
                        ->badge(),
                    TextEntry::make('bufferAccount.name')->label('Akun Buffer'),
                    TextEntry::make('content')->label('Konten')->state(fn (BufferPost $record): string => $record->contentLabel()),
                    TextEntry::make('content_type')->label('Jenis konten')->state(fn (BufferPost $record): string => BufferPostsTable::contentTypeLabel($record->contentType())),
                    TextEntry::make('processing_stage')->label('Tahap')->formatStateUsing(fn (?string $state): string => BufferPostsTable::stageLabel($state)),
                    TextEntry::make('attempt_count')->label('Jumlah percobaan'),
                    TextEntry::make('scheduled_at')->label('Dijadwalkan')->dateTime('d M Y H:i:s')->timezone(config('app.timezone')),
                    TextEntry::make('started_at')->label('Mulai diproses')->dateTime('d M Y H:i:s')->timezone(config('app.timezone'))->placeholder('-'),
                    TextEntry::make('posted_at')->label('Berhasil pada')->dateTime('d M Y H:i:s')->timezone(config('app.timezone'))->placeholder('-'),
                    TextEntry::make('failed_at')->label('Gagal pada')->dateTime('d M Y H:i:s')->timezone(config('app.timezone'))->placeholder('-'),
                ]),
            Section::make('Diagnosis')
                ->schema([
                    TextEntry::make('quota_guard')
                        ->label('Proteksi kuota API Buffer — hanya baca')
                        ->state(fn (BufferPost $record): string => BufferRateLimit::VERSION.' — '.($record->bufferAccount ? app(BufferRateLimit::class)->description($record->bufferAccount) : 'Akun tidak tersedia.')),
                    TextEntry::make('error_message')->label('Penyebab kegagalan')->placeholder('Tidak ada')->columnSpanFull(),
                    TextEntry::make('current_price_preview')
                        ->label('Pratinjau harga caption/video saat ini — bukan bukti posting lama berubah')
                        ->state(fn (BufferPost $record): ?string => $record->property
                            ? BufferCaptionBuilder::priceLabel($record->property) : null)
                        ->placeholder('Tidak ada properti dipilih'),
                    TextEntry::make('channel_summary')
                        ->label('Hasil per channel')
                        ->state(fn (BufferPost $record): array => collect($record->channel_results)->map(
                            fn (array $result): string => ($result['channelId'] ?? 'unknown').': '.
                                (isset($result['approvalCancelledAt']) ? 'Antrean dibatalkan '.$result['approvalCancelledAt']
                                    : (isset($result['approvalRemovalReviewRequiredAt']) ? 'Perlu peninjauan manual'
                                        : (($result['postId'] ?? null) ? 'Buffer ID '.$result['postId'] : 'gagal - '.($result['error'] ?? 'unknown error'))))
                                .(! empty($result['approvalCancellationError']) ? ' — '.$result['approvalCancellationError'] : '')
                                .(! empty($result['externalLink']) ? ' — '.$result['externalLink'] : ''),
                        )->values()->all())
                        ->listWithLineBreaks()
                        ->placeholder('Belum ada hasil dari Buffer'),
                ]),
            Section::make('Referensi teknis')
                ->columns(2)
                ->collapsed()
                ->schema([
                    TextEntry::make('id')->label('Buffer Post ID'),
                    TextEntry::make('postSlot.id')->label('Slot ID')->placeholder('-'),
                    TextEntry::make('postSlot.claimed_at')->label('Slot diklaim')->dateTime('d M Y H:i:s')->timezone(config('app.timezone'))->placeholder('-'),
                    TextEntry::make('buffer_update_id')->label('Buffer Update ID')->placeholder('-'),
                    TextEntry::make('video_s3_key')->label('Video S3 key')->placeholder('-')->columnSpanFull(),
                    TextEntry::make('property_id')->label('Property ID')->placeholder('-'),
                    TextEntry::make('seratus_product_kode')->label('Kode Seratus')->placeholder('-'),
                    TextEntry::make('other_product_kind')->label('Jenis produk lain')->placeholder('-'),
                    TextEntry::make('posting_safety_fingerprint')->label('Fingerprint kebijakan harga/jadwal (hanya baca)')
                        ->state(fn (): string => hash('sha256', implode('', array_map(
                            fn ($path) => hash_file('sha256', base_path($path)),
                            ['app/Services/BufferCaptionBuilder.php', 'app/Services/PropertyVideoBuilder.php', 'app/Console/Commands/BufferAutoPost.php'],
                        )))),
                    TextEntry::make('quota_guard_fingerprint')->label('Fingerprint kode proteksi kuota (hanya baca)')
                        ->state(fn (): string => hash('sha256', implode('', array_map(
                            fn ($path) => hash_file('sha256', base_path($path)),
                            ['app/Services/BufferQuotaGuard.php', 'app/Services/BufferService.php', 'app/Services/PostingFailureReporter.php', 'app/Services/GitHubIssueCreator.php'],
                        )))),
                ]),
        ]);
    }
}
