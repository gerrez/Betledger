<?php

namespace App\Domain\Statistics;

/**
 * A sport and the totals of its bets in each month that has any.
 */
final readonly class SportMonths
{
    /**
     * @param  array<string, Totals>  $months  by month ("2026-11"); a month without bets in the sport has none
     */
    public function __construct(
        public Group $sport,
        public array $months,
    ) {}
}
