<?php

namespace App\Filament\Resources\Kas\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class KasInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                TextEntry::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'income' => 'success',
                        'expense' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'income' => 'Pendapatan',
                        'expense' => 'Pengeluaran',
                        default => $state,
                    }),

                TextEntry::make('amount')
                    ->label('Jumlah')
                    ->money('IDR'),

                TextEntry::make('description')
                    ->label('Deskripsi'),

                TextEntry::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->date('d F Y'),

                TextEntry::make('category')
                    ->label('Kategori')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'commission' => 'Komisi',
                        'profit_sharing' => 'Bagi Hasil',
                        'other' => 'Lainnya',
                        default => $state ?? '-',
                    }),

                TextEntry::make('kasUnit.name')
                    ->label('Unit Kas')
                    ->default('-'),

                TextEntry::make('transaction.property.title')
                    ->label('Transaksi Terkait')
                    ->default('-'),

                TextEntry::make('notes')
                    ->label('Catatan')
                    ->default('-')
                    ->columnSpanFull(),

                TextEntry::make('createdBy.name')
                    ->label('Dibuat Oleh')
                    ->default('-'),

                TextEntry::make('created_at')
                    ->label('Dibuat Pada')
                    ->dateTime('d F Y H:i'),
            ]);
    }
}
