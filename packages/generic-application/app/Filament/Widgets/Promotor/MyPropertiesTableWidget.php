<?php

namespace App\Filament\Widgets\Promotor;

use App\Models\Property;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class MyPropertiesTableWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role === 'Promotor';
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Properti Saya (Published)')
            ->query(
                Property::query()
                    ->where('property_lister_id', auth()->id())
                    ->where('status', 'Published')
                    ->withCount('socialMediaPosts')
                    ->with('latestBufferPost')
                    ->orderByRaw(
                        'CASE priority WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 WHEN ? THEN 4 ELSE 5 END',
                        [
                            Property::PRIORITY_HIGH,
                            Property::PRIORITY_PAID_ENDORSE,
                            Property::PRIORITY_MEDIUM,
                            Property::PRIORITY_LOW,
                        ],
                    )
                    ->orderBy('updated_at', 'desc')
            )
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(10)
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->limit(50)
                    ->searchable()
                    ->url(fn (Property $r) => url('/dashboard/properties/'.$r->slug)),
                TextColumn::make('priority')
                    ->label('Prioritas')
                    ->badge()
                    ->color(fn (?string $state) => match ($state) {
                        Property::PRIORITY_HIGH => 'danger',
                        Property::PRIORITY_PAID_ENDORSE => 'warning',
                        Property::PRIORITY_MEDIUM => 'info',
                        Property::PRIORITY_LOW => 'gray',
                        default => 'gray',
                    })
                    ->placeholder('—'),
                TextColumn::make('harga_global')
                    ->label('Harga')
                    ->prefix('Rp ')
                    ->numeric(thousandsSeparator: '.'),
                TextColumn::make('social_media_posts_count')
                    ->label('Total Posting'),
                TextColumn::make('latestBufferPost.posted_at')
                    ->label('Terakhir Posting (Buffer)')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Belum pernah'),
                TextColumn::make('status_updated_at')
                    ->label('Status Diupdate')
                    ->since()
                    ->placeholder('Belum pernah'),
            ])
            ->emptyStateHeading('Belum ada properti Published')
            ->emptyStateDescription('Tambahkan properti baru atau publish draft Anda untuk muncul di sini.');
    }
}
