<?php

namespace App\Domain\Statistics;

use Carbon\CarbonImmutable;

/**
 * The form after one settled bet: ROI and strike rate of the window of bets that ends with
 * it, as unrounded fractions defined as in Totals (null when there is nothing to divide by).
 */
final readonly class RollingPoint
{
    public function __construct(
        /** The event date of the bet, the last one in the window. */
        public CarbonImmutable $at,
        public ?string $roi,
        public ?string $strikeRate,
    ) {}
}
