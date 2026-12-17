<?php

namespace App\Filament\Resources\TugasPostingRumah123\Pages;

use App\Contracts\StaffGuidance;
use App\Filament\Resources\TugasPostingRumah123\TugasPostingRumah123Resource;
use Filament\Resources\Pages\ListRecords;

class ListTugasPostingRumah123 extends ListRecords
{
    protected static string $resource = TugasPostingRumah123Resource::class;

    public function getSubheading(): ?string
    {
        return app(StaffGuidance::class)->rumah123Upload();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
