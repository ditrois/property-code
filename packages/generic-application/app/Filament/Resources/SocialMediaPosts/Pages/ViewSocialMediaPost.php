<?php

namespace App\Filament\Resources\SocialMediaPosts\Pages;

use App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSocialMediaPost extends ViewRecord
{
    protected static string $resource = SocialMediaPostResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
