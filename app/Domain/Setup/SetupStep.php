<?php

namespace App\Domain\Setup;

/**
 * The steps of the Home setup card (8.8), in the order a new account takes them.
 */
enum SetupStep: string
{
    case Preferences = 'preferences';
    case Bookmaker = 'bookmaker';
    case FirstBet = 'first-bet';

    public function label(): string
    {
        return match ($this) {
            self::Preferences => 'Choose your currency and time zone',
            self::Bookmaker => 'Add a bookmaker',
            self::FirstBet => 'Record your first bet',
        };
    }
}
