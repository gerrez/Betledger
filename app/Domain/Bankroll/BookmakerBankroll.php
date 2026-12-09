<?php

namespace App\Domain\Bankroll;

use App\Domain\AccountType;

/**
 * One account's row of the bankroll: its figures in its own currency, or in the base
 * currency when its bets are in another currency than its own (`$inBaseCurrency`).
 */
final readonly class BookmakerBankroll
{
    public function __construct(
        public int $bookmakerId,
        public string $name,
        public bool $isActive,
        public BankrollFigures $figures,
        /** Sum of deposits, in the figures' currency. */
        public int $deposits,
        /** Sum of withdrawals, in the figures' currency. */
        public int $withdrawals,
        /** Whether the row is shown in the base currency instead of the account's own. */
        public bool $inBaseCurrency,
        /** The balance in the base currency, as it would count in the total balance. */
        public int $balanceInBase,
        public AccountType $type = AccountType::Bookmaker,
        /** Whether the balance is part of the total balance ("Not in total" when not). */
        public bool $countsInTotal = true,
        /** Sum of what transfers put into the account, in the figures' currency. */
        public int $transfersIn = 0,
        /** Sum of what transfers took out of the account, in the figures' currency. */
        public int $transfersOut = 0,
    ) {}

    public function hasActivity(): bool
    {
        return $this->figures->bets > 0
            || $this->deposits > 0
            || $this->withdrawals > 0
            || $this->transfersIn > 0
            || $this->transfersOut > 0;
    }
}
