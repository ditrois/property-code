<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Models\Property;
use App\Support\PrivateMediaUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** No operating property edit hooks or other property fields are mounted. */
final class FixturePropertyDocumentsResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static bool $shouldRegisterNavigation = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('slug', 'fixture-private-documents');
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->role === 'Admin' && $record->slug === 'fixture-private-documents';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            PrivateMediaUpload::configure(FileUpload::make('photo_shm'), 'property/shm')->multiple()->image(),
            PrivateMediaUpload::configure(FileUpload::make('photo_zona'), 'property/zona')->multiple()->image(),
        ]);
    }

    public static function getPages(): array
    {
        return ['edit' => EditFixturePropertyDocuments::route('/{record}/edit')];
    }

    public static function getIndexUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null,
        ?Model $tenant = null, bool $shouldGuessMissingParameters = false): string
    {
        return route('properties.index', absolute: $isAbsolute);
    }
}
