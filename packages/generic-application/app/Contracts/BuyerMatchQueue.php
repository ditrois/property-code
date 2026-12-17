<?php

namespace App\Contracts;

interface BuyerMatchQueue
{
    public function queueNewBuyer(int $buyerId): void;
}
