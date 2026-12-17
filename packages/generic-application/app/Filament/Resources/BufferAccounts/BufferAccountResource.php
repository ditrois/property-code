<?php

namespace App\Filament\Resources\BufferAccounts;

use App\Filament\Resources\BufferAccounts\Pages\CreateBufferAccount;
use App\Filament\Resources\BufferAccounts\Pages\EditBufferAccount;
use App\Filament\Resources\BufferAccounts\Pages\ListBufferAccounts;
use App\Filament\Resources\BufferAccounts\Schemas\BufferAccountForm;
use App\Filament\Resources\BufferAccounts\Tables\BufferAccountTable;
use App\Models\BufferAccount;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class BufferAccountResource extends Resource
{
    protected static ?string $model = BufferAccount::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Akun Buffer';
    protected static ?string $modelLabel = 'Akun Buffer';
    protected static ?string $pluralModelLabel = 'Akun Buffer';

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public static function getNavigationSort(): ?int
    {
        return 5;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canView($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function form(Schema $schema): Schema
    {
        return BufferAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BufferAccountTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBufferAccounts::route('/'),
            'create' => CreateBufferAccount::route('/create'),
            'edit' => EditBufferAccount::route('/{record}/edit'),
        ];
    }
}
