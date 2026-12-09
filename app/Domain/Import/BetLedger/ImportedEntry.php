<?php

namespace App\Domain\Import\BetLedger;

/**
 * What the import does with one bet of the file (its rows grouped by `bet_id`): create
 * `bet`, or skip it or report an error, both with a reason for the user. `line` is the
 * bet's first line in the file.
 */
final readonly class ImportedEntry
{
    private function __construct(
        public string $betId,
        public int $line,
        public BetOutcome $outcome,
        public ?ImportedBet $bet,
        public ?string $reason,
    ) {}

    public static function bet(string $betId, int $line, ImportedBet $bet): self
    {
        return new self($betId, $line, BetOutcome::Import, $bet, null);
    }

    public static function skipped(string $betId, int $line, string $reason): self
    {
        return new self($betId, $line, BetOutcome::Skip, null, $reason);
    }

    public static function error(string $betId, int $line, string $reason): self
    {
        return new self($betId, $line, BetOutcome::Error, null, $reason);
    }
}
