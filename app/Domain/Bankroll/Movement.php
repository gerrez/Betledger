<?php

namespace App\Domain\Bankroll;

/**
 * A deposit, a withdrawal or one side of a transfer, on its calendar date.
 */
final readonly class Movement
{
    /**
     * @param  string  $day  Y-m-d
     * @param  int  $amount  minor units of the account's currency, above zero
     */
    public function __construct(
        public int $accountId,
        public MovementType $type,
        public string $day,
        public int $amount,
    ) {}
}
