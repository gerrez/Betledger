<?php

namespace App\Domain\Statistics;

use Carbon\CarbonImmutable;

/**
 * A calendar month and the totals of the bets whose event is in it.
 */
final readonly class MonthTotals
{
    public function __construct(
        /** The first day of the month. */
        public CarbonImmutable $start,
        public Totals $totals,
    ) {}
}
