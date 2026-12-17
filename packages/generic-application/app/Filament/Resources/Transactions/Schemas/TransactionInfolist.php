<?php

namespace App\Filament\Resources\Transactions\Schemas;

use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Schema;

class TransactionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Transaction Details Section
                Section::make('Transaction Details')
                    ->schema([
                        TextEntry::make('buyer.name')
                            ->label('Buyer')
                            ->size('lg')
                            ->weight('bold')
                            ->columnSpanFull(),

                        TextEntry::make('notaris.name')
                            ->label('Notaris')
                            ->placeholder('-'),
                            
                        TextEntry::make('property.title')
                            ->label('Property')
                            ->size('lg')
                            ->url(fn ($record) => route('filament.dashboard.resources.properties.view', ['record' => $record->property]))
                            ->columnSpanFull(),
                            
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'pending' => 'warning',
                                'dalam_proses' => 'info',
                                'selesai' => 'success',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state))),
                            
                        TextEntry::make('harga_deal_global')
                            ->label('Harga Deal Global')
                            ->money('IDR', 0)
                            ->size('lg'),
                            
                        TextEntry::make('total_commission')
                            ->label('Total Commission')
                            ->money('IDR', 0)
                            ->size('lg'),
                    ])
                    ->columns(2),
                    
                // Commission Payments Section
                Section::make('Commission Payments')
                    ->schema([
                        ViewEntry::make('commission_payments')
                            ->view('filament.infolists.components.commission-payments')
                            ->extraAttributes([
                                'payments' => fn ($record) => $record->commission_payments ?? []
                            ]),
                    ]),
                    
                // Additional Information Section
                Section::make('Additional Information')
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Created At')
                            ->dateTime('d M Y H:i')
                            ->placeholder('-'),
                            
                        TextEntry::make('createdBy.name')
                            ->label('Created By')
                            ->placeholder('-'),
                            
                        TextEntry::make('notes')
                            ->label('Notes')
                            ->markdown()
                            ->prose()
                            ->placeholder('No notes available')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }
}
