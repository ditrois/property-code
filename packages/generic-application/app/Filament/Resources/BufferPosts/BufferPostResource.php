<?php

namespace App\Filament\Resources\BufferPosts;

use App\Filament\Resources\BufferPosts\Pages\ListBufferPosts;
use App\Filament\Resources\BufferPosts\Pages\ViewBufferPost;
use App\Filament\Resources\BufferPosts\Schemas\BufferPostInfolist;
use App\Filament\Resources\BufferPosts\Tables\BufferPostsTable;
use App\Filament\Resources\BufferPosts\Widgets\BufferPostStats;
use App\Models\BufferPost;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BufferPostResource extends Resource
{
    protected static ?string $model = BufferPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $navigationLabel = 'Riwayat Posting Buffer';

    protected static ?string $modelLabel = 'Posting Buffer';

    protected static ?string $pluralModelLabel = 'Riwayat Posting Buffer';

    protected static ?string $recordTitleAttribute = 'id';

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager'], true);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canView($record): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['bufferAccount', 'property', 'postSlot']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return BufferPostInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BufferPostsTable::configure($table);
    }

    public static function getWidgets(): array
    {
        return [BufferPostStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBufferPosts::route('/'),
            'view' => ViewBufferPost::route('/{record}'),
        ];
    }
}
