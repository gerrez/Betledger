<?php

namespace App\Domain\Import\BetLedger;

use App\Domain\Export\BetsCsv;

/**
 * Reads the CSV of BetLedger's own export (Settings → Export, BetsCsv) into rows.
 * Columns are found by their header names, not their position, and columns the import
 * doesn't know are ignored.
 */
final class BetsFile
{
    private const BYTE_ORDER_MARK = "\u{FEFF}";

    /**
     * @return list<FileRow>
     *
     * @throws InvalidBetsFile when the file is empty, lacks a column, or has a malformed row
     */
    public static function parse(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new InvalidBetsFile('The file could not be read.');
        }

        fwrite($stream, $contents);
        rewind($stream);

        try {
            return self::readRows($stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  resource  $stream
     * @return list<FileRow>
     */
    private static function readRows($stream): array
    {
        $header = self::readRecord($stream);

        if ($header === null || $header === [null]) {
            throw new InvalidBetsFile('The file is empty.');
        }

        $header[0] = str_starts_with((string) $header[0], self::BYTE_ORDER_MARK) ? substr((string) $header[0], strlen(self::BYTE_ORDER_MARK)) : $header[0];
        $positions = self::columnPositions(array_map(fn (?string $name): string => trim((string) $name), $header));

        $rows = [];
        $line = 2;
        // Columns an older export doesn't have read as empty.
        $addedColumns = array_fill_keys(BetsCsv::ADDED_COLUMNS, '');

        while (($record = self::readRecord($stream)) !== null) {
            $startLine = $line;
            $line += 1 + self::lineBreaks($record);

            if ($record === [null]) {
                continue;
            }

            if (count($record) !== count($header)) {
                throw new InvalidBetsFile("Line {$startLine} has ".count($record).' columns, but the header has '.count($header).'.');
            }

            $values = [
                ...$addedColumns,
                ...array_map(fn (int $position): string => trim((string) $record[$position]), $positions),
            ];
            // Notes are kept exactly as exported, line breaks and spaces at the ends included.
            $values['notes'] = (string) $record[$positions['notes']];

            if ($values['bet_id'] === '') {
                throw new InvalidBetsFile("Line {$startLine} has no bet_id.");
            }

            $rows[] = new FileRow($startLine, $values);
        }

        if ($rows === []) {
            throw new InvalidBetsFile('The file has no bets.');
        }

        return $rows;
    }

    /**
     * @param  list<string>  $header
     * @return array<string, int> the position of each column, by name
     */
    private static function columnPositions(array $header): array
    {
        $positions = [];
        $missing = [];

        foreach (BetsCsv::COLUMNS as $name) {
            $position = array_search($name, $header, true);

            if ($position !== false) {
                $positions[$name] = $position;
            } elseif (! in_array($name, BetsCsv::ADDED_COLUMNS, true)) {
                $missing[] = $name;
            }
        }

        if ($missing !== []) {
            throw new InvalidBetsFile('This is not a BetLedger export: it has no '.implode(', ', $missing).' column'.(count($missing) > 1 ? 's' : '').'.');
        }

        return $positions;
    }

    /**
     * The line breaks inside the record's quoted cells (notes can have them), so the
     * line numbers in messages match the file.
     *
     * @param  list<string|null>  $record
     */
    private static function lineBreaks(array $record): int
    {
        $breaks = 0;

        foreach ($record as $cell) {
            $breaks += substr_count(str_replace("\r\n", "\n", (string) $cell), "\n");
        }

        return $breaks;
    }

    /**
     * The next CSV record, [null] for a blank line, or null at the end of the file.
     *
     * @param  resource  $stream
     * @return list<string|null>|null
     */
    private static function readRecord($stream): ?array
    {
        $record = fgetcsv($stream, null, ',', '"', '');

        return $record === false ? null : $record;
    }
}
