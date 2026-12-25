<?php

namespace App\Domain\Bankroll;

use Carbon\CarbonImmutable;

/**
 * The total balance at the end of one period of the history, with what was deposited and
 * withdrawn in it, in minor units of the base currency.
 */
final readonly class BalancePoint
{
    public function __construct(
        /** The first day of the period. */
        public CarbonImmutable $start,
        public int $balance,
        public int $deposits,
        public int $withdrawals,
    ) {}
}
