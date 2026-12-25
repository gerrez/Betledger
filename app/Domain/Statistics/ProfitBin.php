<?php

namespace App\Domain\Statistics;

/**
 * The settled bets whose profit is in one band of amounts, in minor units of the base
 * currency. An edge belongs to the band nearer 0: a band of wins holds profits above `low`
 * up to and including `high`, one of losses those from and including `low` to below `high`.
 * The band of bets that made exactly 0 has both edges at 0. Bands are numbered from that
 * one: 1, 2 … for wins and -1, -2 … for losses.
 */
final readonly class ProfitBin
{
    public function __construct(
        public int $number,
        public int $low,
        public int $high,
        public int $bets,
        /** What the bets in the band made together. */
        public int $profit,
    ) {}
}
