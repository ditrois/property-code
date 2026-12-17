<?php

namespace App\Filament\Widgets\SocialMediaManager;

use App\Models\SocialMediaPost;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentPostsTableWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role === 'Social Media Manager';
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Posting Terbaru Saya')
            ->query(
                SocialMediaPost::query()
                    ->where('created_by', auth()->id())
                    ->with('property')
                    ->orderBy('created_at', 'desc')
            )
            ->paginated([10, 25])
            ->defaultPaginationPageOption(10)
            ->columns([
                TextColumn::make('created_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i'),
                TextColumn::make('property.title')
                    ->label('Properti')
                    ->limit(50)
                    ->searchable()
                    ->url(fn (SocialMediaPost $r) => $r->property
                        ? url('/dashboard/properties/' . $r->property->slug)
                        : null),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'completed' => 'success',
                        'pending' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->emptyStateHeading('Belum ada posting')
            ->emptyStateDescription('Buka Tugas Posting untuk mulai memposting properti.');
    }
}
