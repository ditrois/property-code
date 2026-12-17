<?php

namespace App\Filament\Resources\SocialMediaPosts\Pages;

use App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource;
use App\Filament\Resources\TugasPostings\TugasPostingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSocialMediaPost extends CreateRecord
{
    protected static string $resource = SocialMediaPostResource::class;

    public ?string $fromPropertyId = null;

    public function mount(): void
    {
        $this->fromPropertyId = request()->query('property_id');

        parent::mount();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        if (! empty($this->fromPropertyId)) {
            return TugasPostingResource::getUrl('index');
        }

        return $this->getResource()::getUrl('index');
    }
}
