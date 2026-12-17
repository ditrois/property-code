<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Jobs\GenerateRumah123Export;
use App\Models\Property;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProperties extends ListRecords
{
    protected static string $resource = PropertyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportToRumah123')
                ->label('Ekspor ke Rumah123')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->visible(fn (): bool => auth()->user()?->role === 'Admin')
                ->requiresConfirmation()
                ->modalHeading('Ekspor properti ke Rumah123 Mass Upload')
                ->modalDescription(function (): string {
                    $count = Property::query()->where('status', 'Published')->whereNull('posted_on_rumah123_at')->count();
                    $assignee = config('rumah123.assignee');
                    return "Akan mengekspor {$count} properti berstatus Published yang belum diposting di Rumah123 "
                        . 'menjadi satu atau beberapa file ZIP (auto-split di 70 MB). '
                        . 'Properti Draft / Sold / Cancel diabaikan. '
                        . "Sebuah issue GitHub akan dibuat dan ditugaskan ke @{$assignee} berisi tautan unduh ZIP.";
                })
                ->modalSubmitActionLabel('Antrekan ekspor')
                ->action(function (): void {
                    $count = Property::query()->where('status', 'Published')->whereNull('posted_on_rumah123_at')->count();

                    if ($count === 0) {
                        Notification::make()
                            ->title('Tidak ada properti yang perlu diekspor')
                            ->body('Semua properti sudah ditandai "Sudah Diposting di Rumah123".')
                            ->warning()
                            ->send();
                        return;
                    }

                    GenerateRumah123Export::dispatch(
                        propertyId: null,
                        requestedByUserId: auth()->id(),
                    );

                    $assignee = config('rumah123.assignee');
                    Notification::make()
                        ->title('Ekspor diantrekan')
                        ->body("Ekspor {$count} properti dijadwalkan. Issue GitHub untuk @{$assignee} akan dibuat setelah ZIP siap.")
                        ->success()
                        ->send();
                }),

            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'published' => Tab::make('Published')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'Published')),
            'all' => Tab::make('All'),
            'draft' => Tab::make('Draft')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'Draft')),
            'sold' => Tab::make('Sold')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'Sold')),
            'cancel' => Tab::make('Cancel')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'Cancel')),
            'expired' => Tab::make('Expired')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'Expired')),
            'deleted' => Tab::make('Deleted')
                ->modifyQueryUsing(fn (Builder $query) => $query->onlyTrashed()),
        ];
    }
}
