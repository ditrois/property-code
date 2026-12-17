<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RiwayatCekLokasiInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail')
                    ->schema([
                        TextEntry::make('buyer.name')
                            ->label('Buyer')
                            ->placeholder('-'),
                        TextEntry::make('property.title')
                            ->label('Property')
                            ->placeholder('-'),
                        TextEntry::make('cek_at')
                            ->label('Tanggal Cek')
                            ->dateTime('d M Y H:i'),
                        TextEntry::make('creator.name')
                            ->label('Dibuat oleh')
                            ->placeholder('-'),
                        TextEntry::make('note')
                            ->label('Catatan')
                            ->columnSpanFull()
                            ->placeholder('-'),
                    ])
                    ->columns(2),
            ]);
    }
}
