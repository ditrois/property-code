<?php

namespace App\Filament\Resources\Activities\Schemas;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\KeyValueEntry;

class ActivityInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Activity Details')
                    ->schema([
                        TextEntry::make('id')->label('ID'),
                        TextEntry::make('log_name')->label('Log Name'),
                        TextEntry::make('description')->label('Description')->columnSpanFull(),
                        TextEntry::make('event')->label('Event'),
                        TextEntry::make('subject_type')->label('Subject Type'),
                        TextEntry::make('subject_id')->label('Subject ID'),
                        TextEntry::make('causer.name')
                            ->label('Causer')
                            ->getStateUsing(fn($record) => $record?->causer?->name ?? '-'),
                        TextEntry::make('created_at')->label('Created At')->dateTime(),
                    ])
                    ->columns(2),

                Section::make('Changes (Properties)')
                    ->schema([
                        KeyValueEntry::make('attributes_flat')
                            ->label('Attributes (After)')
                            ->state(fn ($record) => self::flattenForKeyValue($record->properties['attributes'] ?? []))
                            ->visible(fn ($record) => filled($record->properties['attributes'] ?? null)),

                        KeyValueEntry::make('old_flat')
                            ->label('Old (Before)')
                            ->state(fn ($record) => self::flattenForKeyValue($record->properties['old'] ?? []))
                            ->visible(fn ($record) => filled($record->properties['old'] ?? null)),
                    ])
                    ->collapsible(),
            ]);
    }

    private static function flattenForKeyValue($values): array
    {
        if ($values instanceof \Illuminate\Support\Collection) {
            $values = $values->all();
        }

        if (! is_array($values)) {
            return [];
        }

        $result = [];
        foreach ($values as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $result[(string) $key] = json_encode(
                    $value,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            } elseif (is_bool($value)) {
                $result[(string) $key] = $value ? 'true' : 'false';
            } elseif (is_null($value)) {
                $result[(string) $key] = '';
            } else {
                $result[(string) $key] = (string) $value;
            }
        }
        return $result;
    }
}
