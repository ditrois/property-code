<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Filament\Actions\ConfirmPropertyAvailabilityAction;
use App\Filament\Resources\Properties\PropertyResource;
use App\Models\Property;
use App\Services\PropertyAvailabilityConfirmation;
use Filament\Actions;
use Filament\Actions\Action as InfolistAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;

class ViewProperty extends ViewRecord
{
    protected static string $resource = PropertyResource::class;

    public $fromTugasUpdateStatus = false;

    public function mount($record): void
    {
        if ($redirectUrl = $this->getLegacyIdRedirectUrl($record)) {
            $this->redirect($redirectUrl);

            return;
        }

        parent::mount($record);
        $this->fromTugasUpdateStatus = request()->query('from') === 'tugas-update-status';
    }

    protected function getLegacyIdRedirectUrl(string|int $record): ?string
    {
        if (! is_numeric($record)) {
            return null;
        }

        $property = Property::query()
            ->select(['id', 'slug'])
            ->find((int) $record);

        if (! $property?->slug) {
            return null;
        }

        $url = PropertyResource::getUrl('view', ['record' => $property]);
        $query = request()->getQueryString();

        return filled($query) ? "{$url}?{$query}" : $url;
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        // Add Tugas Update Status actions if coming from that page
        if ($this->fromTugasUpdateStatus) {
            $actions[] = ConfirmPropertyAvailabilityAction::make()
                ->after(function () {
                    $this->redirect(route('filament.dashboard.resources.properties.view', $this->record));
                });

            $actions[] = InfolistAction::make('sudah_laku')
                ->label('Sudah Laku')
                ->button()
                ->color('danger')
                ->icon('heroicon-o-check-badge')
                ->requiresConfirmation()
                ->action(function (PropertyAvailabilityConfirmation $confirmation) {
                    $confirmation->confirmUnavailable($this->record, auth()->user(), 'Sold');
                    $this->record->refresh();

                    Notification::make()
                        ->title('Status diperbarui')
                        ->body('Status properti diperbarui menjadi Sudah Laku')
                        ->success()
                        ->send();

                    // Redirect back to remove the from parameter
                    $this->redirect(route('filament.dashboard.resources.properties.view', $this->record));
                });

            $actions[] = InfolistAction::make('batal_dijual')
                ->label('Batal Dijual')
                ->button()
                ->color('gray')
                ->icon('heroicon-o-x-circle')
                ->requiresConfirmation()
                ->action(function (PropertyAvailabilityConfirmation $confirmation) {
                    $confirmation->confirmUnavailable($this->record, auth()->user(), 'Cancel');
                    $this->record->refresh();

                    Notification::make()
                        ->title('Status diperbarui')
                        ->body('Status properti diperbarui menjadi Batal Dijual')
                        ->success()
                        ->send();

                    // Redirect back to remove the from parameter
                    $this->redirect(route('filament.dashboard.resources.properties.view', $this->record));
                });

            // Add a divider between action groups
            $actions[] = InfolistAction::make('divider')
                ->label('')
                ->color('gray')
                ->extraAttributes(['class' => 'opacity-50 cursor-default'])
                ->disabled();
        }

        // Add existing actions
        $actions = array_merge($actions, [
            InfolistAction::make('facebookMarketplace')
                ->label('FB Marketplace')
                ->icon('heroicon-o-rectangle-stack')
                ->url(fn () => url('/dashboard/fb-marketplace-inventory?propertyId='.$this->record->id))
                ->visible(fn () => auth()->user()?->role === 'Admin'),
            InfolistAction::make('googleMaps')
                ->label('Google Maps')
                ->icon('heroicon-o-map-pin')
                ->color('success')
                ->url(fn () => auth()->user()?->role === 'Promotor'
                    ? $this->record->link_gmaps_share
                    : $this->record->link_gmaps)
                ->openUrlInNewTab()
                ->visible(fn () => auth()->user()?->role === 'Promotor'
                    ? $this->record->status === 'Published'
                        && filled($this->record->link_gmaps_share)
                    : filled($this->record->link_gmaps)),

            InfolistAction::make('googleDrive')
                ->label('Google Drive')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->url(fn () => $this->record->link_gdrive)
                ->openUrlInNewTab()
                ->visible(fn () => ! empty($this->record->link_gdrive)),

            Actions\EditAction::make(),
        ]);

        return $actions;
    }

    public function getFooter(): ?View
    {
        return view('filament.resources.property.comment-section', [
            'record' => $this->record,
        ]);
    }
}
