<?php

namespace App\Domain\Bankroll;

use App\Domain\Statistics\Period;
use Carbon\CarbonImmutable;

/**
 * The total balance over time in the base currency, one point per period.
 */
final readonly class BalanceHistory
{
    /**
     * @param  CarbonImmutable  $from  the first day it covers
     * @param  CarbonImmutable  $to  the last day it covers, which the last point is the balance of
     * @param  int  $opening  the balance before the first day, minor units
     * @param  bool  $hasEarlier  whether any money moved before the first day
     * @param  non-empty-list<BalancePoint>  $points
     * @param  bool  $leavesAccountsOut  whether any account is left out of the total
     */
    public function __construct(
        public Period $period,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public int $opening,
        public bool $hasEarlier,
        public array $points,
        public bool $leavesAccountsOut,
    ) {}
}
