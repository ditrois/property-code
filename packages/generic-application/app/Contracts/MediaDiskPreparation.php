<?php

declare(strict_types=1);

namespace App\Contracts;

interface MediaDiskPreparation
{
    public function prepare(): void;
}
