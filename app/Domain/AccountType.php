<?php

namespace App\Domain;

/**
 * What kind of account a row of `bookmakers` is (see "Bankroll" in docs/spec.md). Only
 * a bookmaker holds bets; a wallet is real money outside a bookmaker (an e-wallet or a
 * bank account) and a virtual account is a made-up one to split money between, such
 * as one bankroll per strategy.
 */
enum AccountType: string
{
    case Bookmaker = 'bookmaker';
    case Wallet = 'wallet';
    case Virtual = 'virtual';

    public function label(): string
    {
        return match ($this) {
            self::Bookmaker => 'Bookmaker',
            self::Wallet => 'Wallet',
            self::Virtual => 'Virtual account',
        };
    }

    /**
     * The heading of a group of accounts of this type.
     */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Bookmaker => 'Bookmakers',
            self::Wallet => 'Wallets',
            self::Virtual => 'Virtual accounts',
        };
    }

    /**
     * What the type is for, as the account form explains it.
     */
    public function description(): string
    {
        return match ($this) {
            self::Bookmaker => 'Where you place bets.',
            self::Wallet => 'Real money outside a bookmaker, like an e-wallet or a bank account. No bets.',
            self::Virtual => 'A made-up account to split money between, like one bankroll per strategy. No bets.',
        };
    }

    public function holdsBets(): bool
    {
        return $this === self::Bookmaker;
    }

    /**
     * Whether a new account of this type counts in the total balance until the user
     * says otherwise: real money does, a virtual account doesn't (it is a share of money
     * already counted elsewhere).
     */
    public function countsInTotalByDefault(): bool
    {
        return $this !== self::Virtual;
    }
}
