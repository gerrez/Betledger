<?php

namespace App\Domain\Import\BetLedger;

use Carbon\CarbonImmutable;

/**
 * A partial cash out of a bet in the file: the amount paid and the part of the stake it
 * cashed out, in minor units of the bet's currency, and when.
 */
final readonly class ImportedPartialCashOut
{
    public function __construct(
        public int $amount,
        public int $stake,
        public CarbonImmutable $cashedOutAt,
    ) {}
}
