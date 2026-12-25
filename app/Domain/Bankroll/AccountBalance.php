<?php

namespace App\Domain\Bankroll;

use App\Domain\Money;

/**
 * An account's balance while its history is added up, day by day. It keeps the sums that
 * BankrollCalculator adds an account up from, so it is rounded the same way: in the
 * account's own currency and converted once at its current rate or, when it has bets in
 * another currency than its own, in the base currency with each sum converted once.
 */
final class AccountBalance
{
    /** What the bets did to the balance, in the account's currency or, with `$inBaseCurrency`, in the base currency. */
    private int $bets = 0;

    /** @var array<value-of<MovementType>, int> minor units of the account's currency */
    private array $movements = [];

    public function __construct(
        public readonly BookmakerAccount $account,
        public readonly bool $inBaseCurrency,
    ) {}

    public function addBets(int $change): void
    {
        $this->bets += $change;
    }

    public function move(MovementType $type, int $amount): void
    {
        $this->movements[$type->value] = ($this->movements[$type->value] ?? 0) + $amount;
    }

    /**
     * The balance in minor units of the base currency.
     */
    public function inBase(): int
    {
        $balance = $this->bets;

        foreach ($this->movements as $type => $amount) {
            $balance += MovementType::from($type)->sign() * ($this->inBaseCurrency ? $this->converted($amount) : $amount);
        }

        return $this->inBaseCurrency ? $balance : $this->converted($balance);
    }

    /**
     * An amount in the account's currency at its current rate.
     */
    public function converted(int $amount): int
    {
        return Money::convert($amount, $this->account->exchangeRate);
    }
}
