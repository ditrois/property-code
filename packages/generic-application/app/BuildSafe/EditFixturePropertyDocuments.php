<?php

declare(strict_types=1);

namespace App\BuildSafe;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use LogicException;

final class EditFixturePropertyDocuments extends EditRecord
{
    protected static string $resource = FixturePropertyDocumentsResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $db = $record->getConnection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:'
            || $record->slug !== 'fixture-private-documents') {
            throw new LogicException('Only the synthetic in-memory media record may be updated.');
        }
        $values = array_map(static fn ($photos): string => json_encode($photos, JSON_THROW_ON_ERROR),
            Arr::only($data, ['photo_shm', 'photo_zona']));
        $db->table($record->getTable())->where('id', $record->getKey())->update($values);

        return $record->refresh();
    }
}
