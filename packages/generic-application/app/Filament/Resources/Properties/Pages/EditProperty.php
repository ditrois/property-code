<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Models\Property;
use App\Support\PropertyPrimaryImage;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProperty extends EditRecord
{
    protected static string $resource = PropertyResource::class;
    
    public $fromTugasLengkapiListing = false;

    public function mount($record): void
    {
        if ($redirectUrl = $this->getLegacyIdRedirectUrl($record)) {
            $this->redirect($redirectUrl);

            return;
        }

        parent::mount($record);
        $this->fromTugasLengkapiListing = request()->query('from') === 'tugas-lengkapi-listing';
        
        // Show missing items notification if coming from Tugas Lengkapi Listing
        if ($this->fromTugasLengkapiListing) {
            $missing = $this->getMissingItems();
            
            if (!empty($missing)) {
                Notification::make()
                    ->title('Yang Kurang Dilengkapi')
                    ->body('Silakan lengkapi: ' . implode(', ', $missing))
                    ->warning()
                    ->persistent()
                    ->send();
            }
        }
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

        $url = PropertyResource::getUrl('edit', ['record' => $property]);
        $query = request()->getQueryString();

        return filled($query) ? "{$url}?{$query}" : $url;
    }
    
    protected function getMissingItems(): array
    {
        $missing = [];
        $record = $this->record;
        
        // Check foto SHM (only for category_id == 3 and if shm_not_provided is false)
        if ($record->category_id == 3 && !$record->shm_not_provided) {
            if (empty($record->photo_shm) || (is_array($record->photo_shm) && count($record->photo_shm) === 0)) {
                $missing[] = 'Foto SHM';
            }
        }
        
        // Check Google Maps link
        if (empty($record->link_gmaps)) {
            $missing[] = 'Google Maps Link';
        }
        
        // Check foto zona (only for category_id == 3 and if shm_not_provided is false)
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
        
        return $missing;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (auth()->user()?->role === 'Promotor') {
            unset($data['link_gmaps_share']);
        }

        $data = PropertyPrimaryImage::applySelection($data);

        // Only an Admin can flip an unverified property to Published.
        // Everyone else is forced back to whatever the current status is.
        if (
            auth()->user()?->role !== 'Admin'
            && ($data['status'] ?? null) === 'Published'
            && ! $this->record->isVerified()
        ) {
            $data['status'] = $this->record->status ?? 'Draft';

            Notification::make()
                ->warning()
                ->title('Hanya Admin yang dapat memverifikasi properti baru')
                ->body('Status tetap pada ' . $data['status'] . '. Hubungi Admin untuk verifikasi.')
                ->persistent()
                ->send();
        }

        return $data;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['primary_image_selection'] = PropertyPrimaryImage::selectionForPath(
            $data['primary_image'] ?? null,
            $data['photos'] ?? [],
            $data['photo_denah'] ?? [],
        );

        return $data;
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Properti berhasil disimpan');
    }
}
