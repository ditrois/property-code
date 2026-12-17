<?php

namespace App\Filament\Resources\SocialMediaPosts\Pages;

use App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSocialMediaPosts extends ListRecords
{
    protected static string $resource = SocialMediaPostResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
