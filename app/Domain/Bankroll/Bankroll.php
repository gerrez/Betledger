<?php

namespace App\Domain\Bankroll;

use App\Domain\AccountType;

/**
 * The user's bankroll: one row per bookmaker listed, and the total in the base currency.
 */
final readonly class Bankroll
{
    /**
     * @param  list<BookmakerBankroll>  $rows
     */
    public function __construct(
        public array $rows,
        public BankrollFigures $total,
    ) {}

    /**
     * The rows grouped by account type (AccountType::group()).
     *
     * @return list<array{type: AccountType, items: list<BookmakerBankroll>}>
     */
    public function byType(): array
    {
        return AccountType::group($this->rows, fn (BookmakerBankroll $row): AccountType => $row->type);
    }

    /**
     * Whether any account is left out of the total balance.
     */
    public function leavesAccountsOut(): bool
    {
        foreach ($this->rows as $row) {
            if (! $row->countsInTotal) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether any bookmaker has bets or transactions.
     */
    public function hasActivity(): bool
    {
        foreach ($this->rows as $row) {
            if ($row->hasActivity()) {
                return true;
            }
        }

        return false;
    }
}
