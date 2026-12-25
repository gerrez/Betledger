<?php

namespace App\Domain\Statistics;

/**
 * ROI and strike rate over the last `window` settled bets, after each bet of a range.
 */
final readonly class RollingSeries
{
    /**
     * @param  list<RollingPoint>  $points  in event order, one per settled bet of the range from the first that ends a full window
     * @param  RollingPoint|null  $before  the form when the range started: after the last bet before it, if that ended a full window
     * @param  int  $available  the settled bets there are to fill a window with, at most those of the range plus one window before it
     */
    public function __construct(
        public int $window,
        public array $points,
        public ?RollingPoint $before,
        public int $available,
    ) {}

    /**
     * How many more settled bets the first full window needs; 0 when there is one.
     */
    public function missing(): int
    {
        return max(0, $this->window - $this->available);
    }
}
