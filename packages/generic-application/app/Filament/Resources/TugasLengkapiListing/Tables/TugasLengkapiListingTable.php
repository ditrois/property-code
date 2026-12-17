<?php

namespace App\Filament\Resources\TugasLengkapiListing\Tables;

use App\Models\Property;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TugasLengkapiListingTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(Property::query()
                ->where('status', 'Published')
                ->where(function($query) {
                    $query->where(function($q) {
                        // No foto SHM (only for category_id == 3 and shm_not_provided = false)
                        $q->where('category_id', '=', 3)
                          ->where('shm_not_provided', '=', false)
                          ->where(function($subQ) {
                              $subQ->whereNull('photo_shm')
                                   ->orWhereJsonLength('photo_shm', 0);
                          });
                    })
                    ->orWhere(function($q) {
                        // No Google Maps link
                        $q->whereNull('link_gmaps')
                          ->orWhere('link_gmaps', '');
                    })
                    ->orWhere(function($q) {
                        // No foto zona (only for category_id == 3 and shm_not_provided = false)
                        $q->where('category_id', '=', 3)
                          ->where('shm_not_provided', '=', false)
                          ->where(function($subQ) {
                              $subQ->whereNull('photo_zona')
                                   ->orWhereJsonLength('photo_zona', 0);
                          });
                    })
                    ->orWhere(function($q) {
                        // No orang terkait
                        $q->whereDoesntHave('people');
                    })
                    ->orWhere(function($q) {
                        // No komisi
                        $q->whereNull('komisi')
                          ->orWhere('komisi', '');
                    })
                    ->orWhere(function($q) {
                        // No property images or < 3 images
                        $q->whereNull('photos')
                          ->orWhereJsonLength('photos', '<', 3);
                    });
                })
            )
            ->columns([
                TextColumn::make('title')
                    ->label('Judul Properti')
                    ->sortable()
                    ->searchable(),
                    
                TextColumn::make('lister.name')
                    ->label('Property Lister')
                    ->sortable()
                    ->searchable(),
                    
                TextColumn::make('missing_items')
                    ->label('Yang Kurang')
                    ->state(function ($record) {
                        $missing = [];
                        
                        // Check foto SHM (only for category_id == 3 and shm_not_provided = false)
                        if ($record->category_id == 3 && !$record->shm_not_provided) {
                            if (empty($record->photo_shm) || (is_array($record->photo_shm) && count($record->photo_shm) === 0)) {
                                $missing[] = 'Foto SHM';
                            }
                        }
                        
                        // Check Google Maps link
                        if (empty($record->link_gmaps)) {
                            $missing[] = 'Google Maps Link';
                        }
                        
                        // Check foto zona (only for category_id == 3 and shm_not_provided = false)
                        if ($record->category_id == 3 && !$record->shm_not_provided) {
                            if (empty($record->photo_zona) || (is_array($record->photo_zona) && count($record->photo_zona) === 0)) {
                                $missing[] = 'Foto Zona';
                            }
                        }
                        
                        // Check orang terkait
                        if ($record->people->isEmpty()) {
                            $missing[] = 'Orang Terkait';
                        }
                        
                        // Check komisi
                        if (empty($record->komisi)) {
                            $missing[] = 'Komisi';
                        }
                        
                        // Check property images
                        if (empty($record->photos) || (is_array($record->photos) && count($record->photos) < 3)) {
                            $missing[] = 'Foto Properti (min. 3)';
                        }
                        
                        return implode(', ', $missing);
                    })
                    ->wrap()
                    ->columnSpan(2),
                    
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime()
                    ->since()
                    ->sortable(),
                    
                TextColumn::make('delay_status')
                    ->label('Status')
                    ->state(function ($record) {
                        $daysLate = round(now()->diffInDays($record->created_at, true));
                        
                        return "Terlambat {$daysLate} Hari";
                    })
                    ->badge()
                    ->color(function ($record) {
                        $daysLate = round(now()->diffInDays($record->created_at, true));
                        
                        if ($daysLate >= 7) {
                            return 'danger';
                        }
                        
                        return 'gray';
                    }),
            ])
            ->filters([
                SelectFilter::make('property_lister_id')
                    ->label('Property Lister')
                    ->options(function () {
                        return User::orderBy('name')
                            ->pluck('name', 'id')
                            ->toArray();
                    })
                    ->default(auth()->id())
                    ->searchable()
                    ->preload(),
            ])
            ->recordUrl(fn (Property $record) => route('filament.dashboard.resources.properties.edit', [
                'record' => $record,
                'from' => 'tugas-lengkapi-listing'
            ]))
            ->actions([
                // Actions if needed
            ])
            ->bulkActions([
                // Bulk actions if needed
            ]);
    }
}
