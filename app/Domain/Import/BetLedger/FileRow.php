<?php

namespace App\Domain\Import\BetLedger;

/**
 * One row of a BetLedger export: one selection of a bet, with the bet's columns repeated.
 * Values are trimmed, except notes; an empty string stands for no value.
 */
final readonly class FileRow
{
    /**
     * @param  int  $line  the line of the file the row starts on, counting the header as line 1
     * @param  array<string, string>  $values  by column name (BetsCsv::COLUMNS)
     */
    public function __construct(
        public int $line,
        public array $values,
    ) {}

    public function value(string $column): string
    {
        return $this->values[$column];
    }

    /**
     * The value, or null when the cell is empty.
     */
    public function optional(string $column): ?string
    {
        $value = $this->values[$column];

        return $value === '' ? null : $value;
    }
}
