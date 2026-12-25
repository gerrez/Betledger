<?php

namespace App\Domain\Bankroll;

/**
 * What moved money into or out of an account, other than its bets.
 */
enum MovementType: string
{
    case Deposit = 'deposit';
    case Withdrawal = 'withdrawal';
    case TransferIn = 'transfer-in';
    case TransferOut = 'transfer-out';

    /**
     * 1 when it adds to the account's balance, -1 when it takes from it.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Deposit, self::TransferIn => 1,
            self::Withdrawal, self::TransferOut => -1,
        };
    }
}
