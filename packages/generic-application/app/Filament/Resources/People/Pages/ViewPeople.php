<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PeopleResource;
use App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource;
use App\Filament\Resources\Transactions\TransactionResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;

class ViewPeople extends ViewRecord
{
    protected static string $resource = PeopleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('whatsapp')
                ->label('Chat on WhatsApp')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->color('success')
                ->url(function () {
                    // Remove all non-numeric characters
                    $number = preg_replace('/[^0-9]/', '', $this->record->whatsapp_number);
                    // Remove leading zeros
                    $number = ltrim($number, '0');
                    return 'https://wa.me/' . $number;
                })
                ->openUrlInNewTab()
                ->visible(fn () => !empty($this->record->whatsapp_number)),
            Actions\Action::make('createTransaction')
                ->label('Buat Transaksi')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->url(fn () => TransactionResource::getUrl('create', ['buyer_id' => $this->record->id]))
                ->visible(fn () => $this->record->category === 'Buyer'),
            Actions\Action::make('cekLokasi')
                ->label('Cek Lokasi')
                ->icon('heroicon-o-map-pin')
                ->color('info')
                ->url(fn () => RiwayatCekLokasiResource::getUrl('create', ['buyer_id' => $this->record->id])),
            Actions\EditAction::make(),
        ];
    }

    public function getFooter(): ?View
    {
        return view('filament.resources.people.comment-section', [
            'record' => $this->record,
        ]);
    }
}
