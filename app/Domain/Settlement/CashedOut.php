<?php

namespace App\Domain\Settlement;

use InvalidArgumentException;

/**
 * What partial cash outs took out of a bet: the part of the stake cashed out and the
 * amounts the bookmaker paid for it, in minor units of the bet's currency. One partial
 * cash out, or the sum of several; nothing by default.
 */
final readonly class CashedOut
{
    /**
     * @param  int  $stake  minor units: the part of the stake cashed out, 0 or more
     * @param  int  $amount  minor units: what the bookmaker paid for it, 0 or more
     */
    public function __construct(
        public int $stake = 0,
        public int $amount = 0,
    ) {
        if ($stake < 0 || $amount < 0) {
            throw new InvalidArgumentException('A cashed-out stake and amount cannot be negative.');
        }
    }

    public function isNothing(): bool
    {
        return $this->stake === 0 && $this->amount === 0;
    }

    /**
     * The stake still on of a bet with this stake. Something must stay on: cashing out
     * all of it is a cash out.
     *
     * @param  int  $stake  minor units
     * @return int minor units
     */
    public function stakeOn(int $stake): int
    {
        if ($this->stake >= $stake) {
            throw new InvalidArgumentException('Partial cash outs must leave part of the stake on.');
        }

        return $stake - $this->stake;
    }

    /**
     * What the cashed-out part made: the amounts paid less the stake they cashed out for a
     * cash bet, the amounts themselves for a free bet (its stake isn't returned).
     *
     * @return int minor units
     */
    public function profit(bool $isFreeBet): int
    {
        return $isFreeBet ? $this->amount : $this->amount - $this->stake;
    }
}
