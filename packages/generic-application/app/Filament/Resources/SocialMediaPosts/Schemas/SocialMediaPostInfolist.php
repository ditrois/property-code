<?php

namespace App\Filament\Resources\SocialMediaPosts\Schemas;

use App\Models\SocialMedia;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class SocialMediaPostInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Post Information')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextEntry::make('property.title')
                                    ->label('Property')
                                    ->columnSpanFull()
                                    ->extraAttributes(['class' => 'text-lg font-bold']),
                                
                                TextEntry::make('status')
                                    ->badge()
                                    ->color(fn (string $state): string => match ($state) {
                                        'completed' => 'success',
                                        'pending' => 'warning',
                                        default => 'gray',
                                    })
                                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
                                
                                TextEntry::make('created_at')
                                    ->label('Posted On')
                                    ->dateTime('M d, Y h:i A')
                                    ->placeholder('-')
                                    ->color('gray'),
                                
                                TextEntry::make('updated_at')
                                    ->label('Last Updated')
                                    ->dateTime('M d, Y h:i A')
                                    ->placeholder('-')
                                    ->color('gray'),
                            ]),
                    ]),
                
                Section::make('Social Media Posts')
                    ->schema([
                        ViewEntry::make('social_media_links')
                            ->view('filament.infolists.components.social-media-links', [
                                'socialMediaLinks' => $schema->getRecord()?->social_media_links ?? []
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
