<?php

namespace App\Domain\Bankroll;

use App\Domain\AccountType;
use App\Domain\Currency;

/**
 * An account (bookmaker, wallet or virtual) with the sums of its deposits, withdrawals
 * and transfers, in minor units of its currency (they are always in the account's
 * currency).
 */
final readonly class BookmakerAccount
{
    /**
     * @param  string  $exchangeRate  the account's current rate: 1 unit of its currency = this many units of the base currency
     * @param  int  $transactions  how many deposits and withdrawals it has
     * @param  int  $transfersIn  sum of the amounts transfers put into it
     * @param  int  $transfersOut  sum of the amounts transfers took out of it
     * @param  bool  $countsInTotal  whether its balance is part of the total balance
     */
    public function __construct(
        public int $id,
        public string $name,
        public Currency $currency,
        public string $exchangeRate,
        public bool $isActive,
        public int $deposits = 0,
        public int $withdrawals = 0,
        public int $transactions = 0,
        public AccountType $type = AccountType::Bookmaker,
        public bool $countsInTotal = true,
        public int $transfersIn = 0,
        public int $transfersOut = 0,
    ) {}

    /**
     * Whether it has any deposits, withdrawals or transfers.
     */
    public function hasMovements(): bool
    {
        return $this->transactions > 0 || $this->transfersIn > 0 || $this->transfersOut > 0;
    }
}
