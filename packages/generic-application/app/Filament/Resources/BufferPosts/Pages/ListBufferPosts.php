<?php

namespace App\Filament\Resources\BufferPosts\Pages;

use App\Filament\Resources\BufferPosts\BufferPostResource;
use Filament\Resources\Pages\ListRecords;

class ListBufferPosts extends ListRecords
{
    protected static string $resource = BufferPostResource::class;

    public function getSubheading(): ?string
    {
        return 'inactive-account-hold-v1: akun nonaktif menahan pekerjaan baru tanpa posting; hasil lama tetap tersimpan.';
    }

    protected function getHeaderWidgets(): array
    {
        return BufferPostResource::getWidgets();
    }
}
