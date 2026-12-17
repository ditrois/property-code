<?php

namespace App\Filament\Resources\SocialMediaPosts;

use App\Filament\Resources\SocialMediaPosts\Pages\CreateSocialMediaPost;
use App\Filament\Resources\SocialMediaPosts\Pages\EditSocialMediaPost;
use App\Filament\Resources\SocialMediaPosts\Pages\ListSocialMediaPosts;
use App\Filament\Resources\SocialMediaPosts\Pages\ViewSocialMediaPost;
use App\Filament\Resources\SocialMediaPosts\Schemas\SocialMediaPostForm;
use App\Filament\Resources\SocialMediaPosts\Schemas\SocialMediaPostInfolist;
use App\Filament\Resources\SocialMediaPosts\Tables\SocialMediaPostsTable;
use App\Models\SocialMediaPost;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SocialMediaPostResource extends Resource
{
    protected static ?string $model = SocialMediaPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $recordTitleAttribute = 'Social Meida Post';

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    /**
     * Any authenticated staff user can REACH this resource — that's the
     * gate Filament checks before serving the create page (which is the
     * one entry point everyone needs, typically reached via "Buat
     * Postingan" buttons on a property or in the Tugas Posting list).
     *
     * List / view / edit / delete remain restricted to managers below.
     */
    public static function canAccess(): bool
    {
        return auth()->check();
    }

    /** Sidebar entry: managers see it, and Promotor sees it (scoped to
     *  their own posts via getEloquentQuery below). Other staff still
     *  reach the create page via direct links rather than nav. */
    public static function shouldRegisterNavigation(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    public static function canCreate(): bool
    {
        return auth()->check();
    }

    public static function canViewAny(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    public static function canView($record): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    public static function canEdit($record): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    public static function canDelete($record): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (auth()->user()?->role === 'Promotor') {
            $query->where('created_by', auth()->id());
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return SocialMediaPostForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SocialMediaPostInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SocialMediaPostsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialMediaPosts::route('/'),
            'create' => CreateSocialMediaPost::route('/create'),
            'view' => ViewSocialMediaPost::route('/{record}'),
            'edit' => EditSocialMediaPost::route('/{record}/edit'),
        ];
    }
}
