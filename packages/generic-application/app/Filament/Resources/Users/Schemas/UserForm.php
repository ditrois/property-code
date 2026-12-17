<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                TextInput::make('github_username')
                    ->label('GitHub Username')
                    ->maxLength(255)
                    ->helperText('Dipakai untuk assign issue rekomendasi buyer saat properti baru dipublish.'),
                DateTimePicker::make('email_verified_at')
                    ->default(now()),
                TextInput::make('password')
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? $state : null)
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->default(fn (string $operation): ?string => $operation === 'create' ? Str::password(16, letters: true, numbers: true, symbols: true, spaces: false) : null)
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Leave empty to keep current password' : null),
                Select::make('role')
                    ->options([
                        'Admin' => 'Admin',
                        'Promotor' => 'Promotor',
                        'Social Media Manager' => 'Social Media Manager',
                        'Property Lister' => 'Property Lister',
                    ])
                    ->required()
                    ->reactive(),
                Select::make('sorting_logic')
                    ->label('Sorting Logic')
                    ->options([
                        'default' => 'Default',
                        'random' => 'Random',
                    ])
                    ->default('default')
                    ->required()
                    ->visible(fn (callable $get) => $get('role') === 'Social Media Manager')
                    ->helperText('Default: Sort by price. Random: Randomize order, stays same for 7 days then re-randomizes.'),
                Select::make('posting_sosmed_as_id')
                    ->label('Posting Sosmed As')
                    ->relationship(
                        name: 'postingSosmedAs',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn ($query, $record) => $query->when($record, fn ($q) => $q->where('id', '!=', $record->id)),
                    )
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->visible(fn (callable $get) => $get('role') === 'Social Media Manager')
                    ->helperText('When set, Social Media posts created by this user are attributed to the chosen user.'),
                TextInput::make('whatsapp_number')
                    ->label('WhatsApp Number')
                    ->tel()
                    ->required()
                    ->maxLength(20)
                    ->placeholder('+62xxxxxxxxxx'),
            ]);
    }
}
