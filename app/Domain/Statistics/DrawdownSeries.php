<?php

namespace App\Domain\Statistics;

/**
 * How far cumulative profit was below its best so far, one point per period from the first
 * settled bet to the last.
 */
final readonly class DrawdownSeries
{
    /**
     * @param  non-empty-list<DrawdownPoint>  $points
     * @param  Drawdown|null  $deepest  the max drawdown of the same bets' risk figures; null when profit never fell
     * @param  Drawdown  $last  the drawdown after the last bet, 0 at the peak
     */
    public function __construct(
        public Period $period,
        public array $points,
        public ?Drawdown $deepest,
        public Drawdown $last,
    ) {}
}
