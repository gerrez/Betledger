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
     * The rows grouped by account type, bookmakers first, then wallets, then virtual
     * accounts; each group keeps the rows' order and a type without rows is left out.
     *
     * @return list<array{type: AccountType, rows: list<BookmakerBankroll>}>
     */
    public function byType(): array
    {
        $groups = [];

        foreach (AccountType::cases() as $type) {
            $rows = array_values(array_filter($this->rows, fn (BookmakerBankroll $row): bool => $row->type === $type));

            if ($rows !== []) {
                $groups[] = ['type' => $type, 'rows' => $rows];
            }
        }

        return $groups;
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
