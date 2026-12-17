<?php

namespace App\Domain;

/**
 * An amount ready to show, the one way every page writes money (the `<x-money>` Blade
 * component renders it): the sign, the currency symbol where the currency puts it
 * (Money::format()), the profit or loss tone of a signed amount and, for an amount in
 * another currency than the user's base currency, an "≈" amount in the base currency.
 */
final readonly class Amount
{
    /**
     * @param  'profit'|'loss'|'even'  $tone  profit or loss for a signed amount above or below zero, else even
     * @param  string|null  $inBase  the amount in the base currency, "≈ €13.41", when it is in another currency
     */
    private function __construct(
        public string $text,
        public string $tone,
        public ?string $inBase = null,
    ) {}

    /**
     * A stake, payout or balance: "€1,492.00", "1,492.00 kr". A signed amount, a profit or
     * loss, always has "+" or "−" (zero has neither) and the profit or loss tone. Without
     * the symbol, for a table whose heading names the currency once: "+1,492.00".
     */
    public static function of(int $minorUnits, Currency $currency, bool $signed = false, bool $withSymbol = true): self
    {
        return new self(
            text: $withSymbol ? Money::format($minorUnits, $currency, $signed) : Money::formatWithoutSymbol($minorUnits, $signed),
            tone: match (true) {
                ! $signed || $minorUnits === 0 => 'even',
                $minorUnits > 0 => 'profit',
                default => 'loss',
            },
        );
    }

    /**
     * Like of(), plus the amount in the base currency, converted with the bet's rate (1 unit
     * of the amount's currency = rate units of the base currency) and rounded to minor
     * units only here (Money::convert()). An amount already in the base currency gets none.
     */
    public static function withBase(int $minorUnits, Currency $currency, string $exchangeRate, Currency $baseCurrency, bool $signed = false): self
    {
        $amount = self::of($minorUnits, $currency, $signed);

        if ($currency === $baseCurrency) {
            return $amount;
        }

        return new self($amount->text, $amount->tone, '≈ '.Money::format(Money::convert($minorUnits, $exchangeRate), $baseCurrency, $signed));
    }
}
