<?php

namespace App\Domain\Statistics;

/**
 * One value a bet counts under in a breakdown: a bookmaker, sport, tag, … (key = its id),
 * a bet type (key = the BetType value), a pick (key = its text), or none (a bet without a
 * tipster, tags, competition, market or teams), whose key and label are null.
 */
final readonly class Group
{
    public function __construct(
        public int|string|null $key,
        public ?string $label,
    ) {}

    public static function none(): self
    {
        return new self(null, null);
    }

    /**
     * A pick has no list entry: its text, exactly as written, is both key and label. Only
     * outer spaces are ignored, as SQL's TRIM does in BetFilterQuery, so a breakdown row
     * counts the bets its link finds.
     */
    public static function pick(string $pick): self
    {
        $pick = trim($pick, ' ');

        return new self($pick, $pick);
    }

    public function isNone(): bool
    {
        return $this->key === null;
    }
}
