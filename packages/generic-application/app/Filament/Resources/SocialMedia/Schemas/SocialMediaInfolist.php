<?php

namespace App\Filament\Resources\SocialMedia\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class SocialMediaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                IconEntry::make('icon')
                    ->icon(fn ($state) => $state)
                    ->color('primary'),
                TextEntry::make('name'),
                TextEntry::make('url')
                    ->placeholder('-')
                    ->copyable(),
                TextEntry::make('note')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }
}
