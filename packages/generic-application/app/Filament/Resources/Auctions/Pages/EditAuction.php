<?php

namespace App\Filament\Resources\Auctions\Pages;

use App\Filament\Resources\Auctions\AuctionResource;
use App\Models\Auction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAuction extends EditRecord
{
    protected static string $resource = AuctionResource::class;

    /** Set when this save took a synced lot over, so mount-time state isn't lost. */
    protected bool $detachedOnThisSave = false;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * Editing a synced lot takes it over — but only when the edit touched
     * something upstream owns.
     *
     * Without the takeover, the next sync would restore upstream's values and
     * the edit would vanish overnight; a correction that silently un-corrects
     * itself is worse than no correction at all. Detaching costs future upstream
     * updates for this one lot, which is what correcting its title implies
     * anyway.
     *
     * Without the narrowing, though, filling in the research from the research task —
     * zona, the maps pin, the parcel screenshot, none of which upstream ever
     * sends — would cost that lot its bidding deadline and its status flip when
     * the auction ends. Paying that for data upstream does not even have is the
     * opposite of what the rule is for. `Auction::LOCAL_COLUMNS` names what we
     * own; everything else still detaches on sight.
     *
     * The diff runs on getDirty() rather than on the form array so Eloquent's
     * casts decide what changed: a DateTimePicker handing back an equal but
     * differently-typed value is not an edit.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);

        $upstreamDirty = array_diff(array_keys($record->getDirty()), Auction::LOCAL_COLUMNS);

        if ($record->source === Auction::SOURCE_UPSTREAM && $upstreamDirty !== []) {
            $record->source = Auction::SOURCE_MANUAL;
            $this->detachedOnThisSave = true;
        }

        $record->save();

        return $record;
    }

    protected function afterSave(): void
    {
        if (! $this->detachedOnThisSave) {
            return;
        }

        Notification::make()
            ->title('Lot ini sekarang dikelola manual')
            ->body('Karena Anda mengubahnya, sinkronisasi lelang.go.id tidak akan menimpa lot ini lagi. Perubahan dari upstream juga tidak lagi masuk.')
            ->warning()
            ->persistent()
            ->send();
    }
}
