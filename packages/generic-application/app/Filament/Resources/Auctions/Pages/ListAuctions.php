<?php

namespace App\Filament\Resources\Auctions\Pages;

use App\Filament\Resources\Auctions\AuctionResource;
use App\Jobs\SyncAuctionsJob;
use App\Models\Auction;
use App\Models\AuctionSyncLog;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAuctions extends ListRecords
{
    protected static string $resource = AuctionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),


            Action::make('syncNowDirect')
                ->label('Coba Sinkron Langsung')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Coba Sinkron Langsung')
                ->modalDescription('Hanya berhasil kalau server ini bisa akses api.lelang.go.id langsung (dev lokal, atau VPS Indonesia). Di Laravel Cloud ini akan gagal — dan kalau gagal, tidak ada status lot yang diubah.')
                ->visible(fn () => auth()->user()?->role === 'Admin')
                ->action(function () {
                    SyncAuctionsJob::dispatch();

                    Notification::make()
                        ->title('Sinkron langsung dijadwalkan')
                        ->body('Job masuk antrian. Hasilnya muncul di "Sinkron Terakhir" pada dashboard lelang.')
                        ->info()
                        ->send();
                }),
        ];
    }

    /** Helper for the modal: latest sync session timestamp, if any. */
    public function getLastSyncedAtForView(): ?string
    {
        return AuctionSyncLog::query()->latest('id')->first()?->ended_at?->diffForHumans();
    }

    public function getTabs(): array
    {
        return [
            'active' => Tab::make('Aktif')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', Auction::STATUS_ACTIVE)),
            'all' => Tab::make('Semua'),
            'ended' => Tab::make('Berakhir')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', Auction::STATUS_ENDED)),
            'archived' => Tab::make('Diarsipkan')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', Auction::STATUS_ARCHIVED)),
        ];
    }
}
