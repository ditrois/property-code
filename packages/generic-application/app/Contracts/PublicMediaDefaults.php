<?php

namespace App\Contracts;

interface PublicMediaDefaults
{
    /** @return list<string> */
    public function contractorImages(): array;

    public function patokDirectory(): ?string;

    public function backgroundMusicPath(): ?string;
}
