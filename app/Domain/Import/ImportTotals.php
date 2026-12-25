<?php

namespace App\Domain\Import;

use App\Domain\Currency;

/**
 * What the bets an import is about to save add up to in one currency, in minor units. A
 * free bet's stake isn't money staked, so it isn't counted. Profit is that of the settled
 * bets, null when none of them is.
 */
final readonly class ImportTotals
{
    public function __construct(
        public Currency $currency,
        public int $stake,
        public ?int $profit,
    ) {}

    /**
     * One entry per currency, in the order the currencies first appear.
     *
     * @param  list<array{currency: Currency, stake: int, isFreeBet: bool, profit: int|null}>  $bets
     * @return list<self>
     */
    public static function perCurrency(array $bets): array
    {
        $totals = [];

        foreach ($bets as $bet) {
            $code = $bet['currency']->value;
            $before = $totals[$code] ?? new self($bet['currency'], 0, null);

            $totals[$code] = new self(
                $bet['currency'],
                $before->stake + ($bet['isFreeBet'] ? 0 : $bet['stake']),
                $bet['profit'] === null ? $before->profit : ($before->profit ?? 0) + $bet['profit'],
            );
        }

        return array_values($totals);
    }
}
