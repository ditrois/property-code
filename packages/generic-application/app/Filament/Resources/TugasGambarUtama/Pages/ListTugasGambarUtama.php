<?php

namespace App\Filament\Resources\TugasGambarUtama\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\TugasGambarUtama\TugasGambarUtamaResource;
use App\Models\Property;
use App\Support\PropertyPrimaryImage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListTugasGambarUtama extends ListRecords
{
    protected static string $resource = TugasGambarUtamaResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * A row leaves this queue the moment its image is chosen, so the table is
     * scoped to the pending set rather than filtered in the view.
     */
    protected function getTableQuery(): ?Builder
    {
        return TugasGambarUtamaResource::pendingQuery();
    }

    /**
     * Called by the picker modal when an image is clicked.
     *
     * Authorised against PropertyResource::canEdit rather than "is it in my
     * queue": the queue is a listing filter, not a permission, and a Livewire
     * method is reachable with any id a caller cares to send. canEdit is the
     * rule that already governs who may change a property — Promotor only their
     * own, staff any.
     */
    public function setPrimaryImage(int $property, string $path): void
    {
        $record = Property::query()->findOrFail($property);

        abort_unless(PropertyResource::canEdit($record), 403);

        // Only a path that belongs to this property. Without this the parameter
        // would let any string be written into primary_image, which the public
        // cover resolver would then have to shrug off as stale.
        $allowed = array_column(PropertyPrimaryImage::gridItems($record), 'path');

        if (! in_array($path, $allowed, true)) {
            Notification::make()
                ->title('Gambar itu bukan milik properti ini')
                ->danger()
                ->send();

            return;
        }

        $record->update(['primary_image' => $path]);

        Notification::make()
            ->title('Gambar utama disimpan')
            ->body($record->title)
            ->success()
            ->send();

        $this->dispatch('close-modal', id: "{$this->getId()}-action");
    }
}
