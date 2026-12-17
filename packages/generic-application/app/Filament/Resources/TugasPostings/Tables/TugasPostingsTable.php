<?php

namespace App\Filament\Resources\TugasPostings\Tables;

use App\Models\Property;
use Filament\Tables;
use Filament\Tables\Table;

if (!function_exists('format_price_idr')) {
    /**
     * Format price in Indonesian format (Ribu, Juta, Miliar)
     */
    function format_price_idr($price)
    {
        if ($price === null) {
            return '-';
        }
        
        if ($price >= 1000000000) {
            $value = $price / 1000000000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Miliar';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000000) {
            $value = $price / 1000000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Juta';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000) {
            $value = $price / 1000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Ribu';
            return str_replace(',00', '', $formatted);
        }
        
        return number_format($price, 0, ',', '.');
    }
}

class TugasPostingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Property')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => new \Illuminate\Support\HtmlString(view('filament.components.tugas-posting-actions', ['record' => $record])->render())),
                Tables\Columns\TextColumn::make('priority')
                    ->label('Prioritas')
                    ->badge()
                    ->placeholder('-')
                    ->color(fn (?string $state): string => match ($state) {
                        Property::PRIORITY_HIGH => 'danger',
                        Property::PRIORITY_PAID_ENDORSE => 'warning',
                        Property::PRIORITY_MEDIUM => 'info',
                        Property::PRIORITY_LOW => 'gray',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('harga_global')
                    ->label('Harga Global')
                    ->formatStateUsing(function ($record) {
                        $hargaGlobal = $record->harga_global ?? $record->harga_jual;
                        return 'Rp ' . format_price_idr($hargaGlobal);
                    })
                    ->description(fn ($record) => $record->harga_per === 'are' ? 'Harga per are: Rp ' . format_price_idr($record->harga_jual) : null)
                    ->sortable(),
                Tables\Columns\TextColumn::make('user_post_count')
                    ->label('Jumlah Posting')
                    ->sortable()
                    ->getStateUsing(function ($record) {
                        $userId = auth()->id();

                        return $record->socialMediaPosts()
                            ->where('created_by', $userId)
                            ->count();
                    }),
                Tables\Columns\TextColumn::make('last_posted')
                    ->label('Terakhir Diposting')
                    ->getStateUsing(function ($record) {
                        $userId = auth()->id();

                        $lastPost = $record->socialMediaPosts()
                            ->where('created_by', $userId)
                            ->latest()
                            ->first();

                        return $lastPost?->created_at?->diffForHumans() ?? 'Belum Pernah';
                    })
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('priority')
                    ->label('Prioritas')
                    ->options(Property::getPriorityOptions()),
            ])
            ->recordUrl(fn ($record) => \App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource::getUrl('create', ['property_id' => $record->id]))
            ->bulkActions([
                // Remove bulk actions if not needed
            ]);
    }

}