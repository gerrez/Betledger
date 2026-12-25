<?php

namespace App\Domain\Statistics;

use Carbon\CarbonImmutable;

/**
 * One period of the drawdown series and the furthest cumulative profit was below its best
 * so far after any of the period's bets, in minor units of the base currency (0 when every
 * bet in it was at a new high). A period without bets stays where the last bet before it was.
 */
final readonly class DrawdownPoint
{
    public function __construct(
        public CarbonImmutable $start,
        public int $amount,
    ) {}
}
