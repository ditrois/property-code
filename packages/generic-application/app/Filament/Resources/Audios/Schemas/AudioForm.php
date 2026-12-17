<?php

namespace App\Filament\Resources\Audios\Schemas;

use App\Models\Audio;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AudioForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Track')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Track')
                        ->required()
                        ->placeholder('Upbeat Property Reel')
                        ->columnSpanFull(),

                    Select::make('category')
                        ->label('Kategori')
                        ->options(Audio::categoryOptions())
                        ->required()
                        ->default(Audio::CATEGORY_BALI)
                        ->native(false)
                        ->columnSpanFull(),

                    FileUpload::make('file_path')
                        ->label('File Audio')
                        ->required()
                        ->disk(media_disk_name())
                        ->directory('audio')
                        ->visibility('public')
                        ->acceptedFileTypes(['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav'])
                        ->maxSize(20 * 1024) // 20 MB
                        ->helperText('MP3 atau WAV, max 20 MB.')
                        ->columnSpanFull(),

                    Toggle::make('is_active')
                        ->label('Aktif')
                        ->default(true)
                        ->helperText('Hanya track aktif yang dipakai PropertyVideoBuilder.')
                        ->columnSpanFull(),
                ]),
        ]);
    }
}
