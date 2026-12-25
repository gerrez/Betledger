<?php

namespace App\Domain\Bankroll;

use App\Domain\Currency;
use App\Domain\ExchangeRate;
use App\Domain\Money;
use App\Domain\Settlement\CashedOut;

/**
 * A bet as far as the bankroll's history is concerned: what it took out of its account and
 * put back, and on which days. The stake leaves on the day the bet was placed, a partial
 * cash out comes back on its own day, and the rest on the earlier of the event date and the
 * settlement date (see "Charts" in docs/spec.md). Days are local days as Y-m-d.
 */
final readonly class DatedBet
{
    /**
     * @param  int  $stake  minor units of the bet's currency
     * @param  int|null  $profit  minor units of the bet's currency (the stored profit), null while open
     * @param  string  $exchangeRate  the bet's own rate to the base currency
     * @param  string|null  $settledOn  null while open
     * @param  list<array{day: string, cashedOut: CashedOut}>  $partialCashOuts  oldest first
     */
    public function __construct(
        public int $accountId,
        public Currency $currency,
        private int $stake,
        private ?int $profit,
        private string $exchangeRate,
        private bool $isFreeBet,
        private string $placedOn,
        private string $eventOn,
        private ?string $settledOn = null,
        private array $partialCashOuts = [],
    ) {}

    /**
     * What the bet did to its account's balance per day, in minor units of the bet's
     * currency, or of the base currency at the bet's own rate. Each change is the difference
     * between two values that are rounded as BankrollCalculator rounds them, so together the
     * changes are exactly what the bet does to the balance there.
     *
     * @return array<string, int> by day
     */
    public function changes(bool $inBaseCurrency): array
    {
        $rate = $inBaseCurrency ? $this->exchangeRate : ExchangeRate::SAME_CURRENCY;
        $cashedOut = new CashedOut;
        $value = $this->valueWhileOpen($cashedOut, $rate);
        $changes = [$this->placedOn => $value];

        $change = function (string $day, int $newValue) use (&$changes, &$value): void {
            // Money never comes back before the stake left.
            $day = max($day, $this->placedOn);
            $changes[$day] = ($changes[$day] ?? 0) + $newValue - $value;
            $value = $newValue;
        };

        foreach ($this->partialCashOuts as $partial) {
            $cashedOut = new CashedOut($cashedOut->stake + $partial['cashedOut']->stake, $cashedOut->amount + $partial['cashedOut']->amount);
            $change($partial['day'], $this->valueWhileOpen($cashedOut, $rate));
        }

        if ($this->profit !== null) {
            $change(min($this->eventOn, $this->settledOn ?? $this->eventOn), Money::convert($this->profit, $rate));
        }

        return $changes;
    }

    /**
     * What the open bet does to the balance: its stake still on is out, unless it is a free
     * bet, and what the cashed-out part made is in.
     */
    private function valueWhileOpen(CashedOut $cashedOut, string $rate): int
    {
        $openStake = $this->isFreeBet ? 0 : Money::convert($cashedOut->stakeOn($this->stake), $rate);

        return Money::convert($cashedOut->profit($this->isFreeBet), $rate) - $openStake;
    }
}
