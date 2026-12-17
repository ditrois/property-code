<?php

namespace App\Filament\Resources\BufferPosts\Tables;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BufferPostsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('10s')
            ->defaultSort('scheduled_at', 'desc')
            ->columns([
                TextColumn::make('operational_status')
                    ->label('Status')
                    ->state(fn (BufferPost $record): string => $record->operationalStatus())
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'held' => 'Ditahan — verifikasi admin',
                        'scheduled' => 'Terjadwal',
                        'processing' => 'Diproses',
                        'overdue' => 'Terlambat',
                        'posted' => 'Berhasil',
                        'partial' => 'Sebagian berhasil',
                        'failed' => 'Gagal',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'posted' => 'success',
                        'partial', 'overdue' => 'warning',
                        'failed' => 'danger',
                        'processing' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('bufferAccount.name')
                    ->label('Akun')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('scheduled_at')
                    ->label('Jadwal')
                    ->dateTime('d M Y H:i')
                    ->timezone(config('app.timezone'))
                    ->sortable(),
                TextColumn::make('content')
                    ->label('Konten')
                    ->state(fn (BufferPost $record): string => $record->contentLabel())
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('property', fn (Builder $propertyQuery): Builder => $propertyQuery->where('title', 'like', "%{$search}%"))
                        ->orWhere('seratus_product_kode', 'like', "%{$search}%")
                        ->orWhere('other_product_kind', 'like', "%{$search}%")),
                TextColumn::make('content_type')
                    ->label('Jenis')
                    ->state(fn (BufferPost $record): string => self::contentTypeLabel($record->contentType()))
                    ->badge()
                    ->toggleable(),
                TextColumn::make('channels')
                    ->label('Channel')
                    ->state(fn (BufferPost $record): string => $record->successfulChannelCount().' berhasil / '.$record->failedChannelCount().' gagal'),
                TextColumn::make('attempt_count')
                    ->label('Percobaan')
                    ->sortable(),
                TextColumn::make('processing_stage')
                    ->label('Tahap')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::stageLabel($state))
                    ->toggleable(),
                TextColumn::make('error_message')
                    ->label('Penyebab')
                    ->limit(80)
                    ->tooltip(fn (BufferPost $record): ?string => $record->error_message)
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('status_operasional')
                    ->label('Status')
                    ->options([
                        'held' => 'Ditahan — verifikasi admin',
                        'scheduled' => 'Terjadwal',
                        'processing' => 'Diproses',
                        'overdue' => 'Terlambat',
                        'posted' => 'Berhasil',
                        'partial' => 'Sebagian berhasil',
                        'failed' => 'Gagal',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'held' => $query->where('status', BufferPost::STATUS_HELD),
                            'scheduled' => $query->where('status', BufferPost::STATUS_PENDING)->whereNull('started_at')->where('scheduled_at', '>=', now()),
                            'processing' => $query->where('status', BufferPost::STATUS_PENDING)->whereNotNull('started_at'),
                            'overdue' => $query->where('status', BufferPost::STATUS_PENDING)->whereNull('started_at')->where('scheduled_at', '<', now()),
                            'posted' => $query->where('status', BufferPost::STATUS_POSTED)->where(function (Builder $q): void {
                                $q->whereNull('error_message')->orWhere('error_message', 'not like', 'partial:%');
                            }),
                            'partial' => $query->where('status', BufferPost::STATUS_POSTED)->where('error_message', 'like', 'partial:%'),
                            'failed' => $query->where('status', BufferPost::STATUS_FAILED),
                            default => $query,
                        };
                    }),
                SelectFilter::make('buffer_account_id')
                    ->label('Akun')
                    ->relationship('bufferAccount', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('processing_stage')
                    ->label('Tahap')
                    ->options([
                        'scheduled' => 'Terjadwal',
                        'missed_schedule' => 'Jadwal terlewat — tidak diulang',
                        'account_inactive' => 'Akun nonaktif — tidak diulang',
                        'validation' => 'Validasi',
                        'content_selection' => 'Pemilihan konten',
                        'media_generation' => 'Pembuatan video',
                        'buffer_api' => 'Kirim ke Buffer',
                        'completed' => 'Selesai',
                        'queue_failed' => 'Queue gagal',
                    ]),
                SelectFilter::make('content_type')
                    ->label('Jenis konten')
                    ->options([
                        'property' => 'Listing properti',
                        'seratus_art' => 'Seratus Art',
                        'sosmed_kos' => 'Sosmed Kos',
                        'jasa_drone' => 'Jasa Drone',
                        'master_cpns' => 'Master CPNS',
                        'loker_gianyar' => 'Loker Gianyar',
                        'jasa_pengukuran' => 'Jasa Pengukuran',
                        'patok_bpn' => 'Patok BPN',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $type = $data['value'] ?? null;

                        if ($type === 'property') {
                            return $query->whereNull('seratus_product_kode')->whereNull('other_product_kind')
                                ->where(fn (Builder $q): Builder => $q->whereNotNull('property_id')
                                    ->orWhereHas('bufferAccount', fn (Builder $account): Builder => $account->where('promote_loker_gianyar', false)))
                                ->whereHas('bufferAccount', fn (Builder $account): Builder => $account
                                    ->where('name', '!=', BufferAccount::SERATUS_ART_NAME)
                                    ->where('promote_jasa_drone', false)
                                    ->where('promote_master_cpns', false)
                                    ->where('promote_sosmed_kos', false));
                        }

                        if ($type === 'loker_gianyar') {
                            return $query->where(fn (Builder $q): Builder => $q
                                ->where('other_product_kind', $type)
                                ->orWhere(fn (Builder $pending): Builder => $pending->whereNull('property_id')->whereNull('auction_id')
                                    ->whereNull('seratus_product_kode')->whereNull('other_product_kind')
                                    ->whereHas('bufferAccount', fn (Builder $account): Builder => $account->where('promote_loker_gianyar', true))));
                        }

                        if ($type === 'seratus_art') {
                            return $query->where(fn (Builder $q): Builder => $q
                                ->whereNotNull('seratus_product_kode')
                                ->orWhereHas('bufferAccount', fn (Builder $account): Builder => $account->where('name', BufferAccount::SERATUS_ART_NAME)));
                        }

                        if ($type === 'jasa_drone') {
                            return $query->where(fn (Builder $q): Builder => $q
                                ->where('other_product_kind', $type)
                                ->orWhereHas('bufferAccount', fn (Builder $account): Builder => $account->where('promote_jasa_drone', true)));
                        }

                        if ($type === 'sosmed_kos') {
                            return $query->where(fn (Builder $q): Builder => $q
                                ->where('other_product_kind', $type)
                                ->orWhereHas('bufferAccount', fn (Builder $account): Builder => $account->where('promote_sosmed_kos', true)));
                        }

                        if ($type === 'master_cpns') {
                            return $query->where(fn (Builder $q): Builder => $q
                                ->where('other_product_kind', $type)
                                ->orWhereHas('bufferAccount', fn (Builder $account): Builder => $account->where('promote_master_cpns', true)));
                        }

                        return $type ? $query->where('other_product_kind', $type) : $query;
                    }),
                Filter::make('scheduled_at')
                    ->label('Rentang jadwal')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('scheduled_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('scheduled_at', '<=', $date))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function stageLabel(?string $stage): string
    {
        return match ($stage) {
            'approval_hold' => 'Ditahan — verifikasi admin',
            'approval_cancel_error' => 'Pembatalan Buffer belum berhasil',
            'approval_removal_review' => 'Perlu peninjauan posting lama',
            'scheduled' => 'Terjadwal',
            'missed_schedule' => 'Jadwal terlewat — tidak diulang',
            'account_inactive' => 'Akun nonaktif — tidak diulang',
            'validation' => 'Validasi',
            'content_selection' => 'Pemilihan konten',
            'media_generation' => 'Pembuatan video',
            'buffer_api' => 'Kirim ke Buffer',
            'completed' => 'Selesai',
            'queue_failed' => 'Queue gagal',
            default => $stage ?: '-',
        };
    }

    public static function contentTypeLabel(string $type): string
    {
        return match ($type) {
            'property' => 'Listing properti',
            'seratus_art' => 'Seratus Art',
            'sosmed_kos' => 'Sosmed Kos',
            'jasa_drone' => 'Jasa Drone',
            'jasa_pengukuran' => 'Jasa Pengukuran',
            'patok_bpn' => 'Patok BPN',
            default => str($type)->replace('_', ' ')->title()->toString(),
        };
    }
}
