<?php

namespace App\Filament\Resources\SocialMedia\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;

class SocialMediaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('url')
                    ->url()
                    ->required(),
                Select::make('icon')
                    ->options([
                        'si-facebook' => 'Facebook',
                        'si-instagram' => 'Instagram',
                        'si-x' => 'X (Twitter)',
                        'si-youtube' => 'YouTube',
                        'si-tiktok' => 'TikTok',
                        'si-whatsapp' => 'WhatsApp',
                        'si-threads' => 'Threads',
                    ])
                    ->searchable()
                    ->required()
                    ->suffixIcon(fn ($state) => $state)
                    ->suffixIconColor('primary'),
                Textarea::make('note')
                    ->columnSpanFull(),
                Toggle::make('wajib')
                    ->label('Wajib diisi saat buat post')
                    ->default(true)
                    ->helperText('Kalau ON, link untuk platform ini wajib diisi di form Social Media Post. Kalau OFF, link-nya opsional.')
                    ->columnSpanFull(),
            ]);
    }
}
