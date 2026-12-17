<?php

namespace App\Filament\Resources\SocialMediaPosts\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSocialMediaPost extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = SocialMediaPostResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Social Media Manager', 'Promotor']);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
