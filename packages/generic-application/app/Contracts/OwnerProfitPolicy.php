<?php

namespace App\Contracts;

interface OwnerProfitPolicy
{
    /** @return list<array{label: string, amount: float, basis: string}> */
    public function shares(float $netIncome): array;
}
