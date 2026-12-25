<?php

namespace App\Domain;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * How a user reads and types numeric dates: dd/mm/yyyy (the default), yyyy-mm-dd or
 * mm/dd/yyyy. Stored on `users.date_format` as the pattern itself, which is also the
 * label and the date field's placeholder.
 *
 * Forms hold dates as typed in this format; `parse()` turns them into an ISO date
 * (Y-m-d) for the time zone class (`LocalTime::toUtc()`) and `format()` turns a date
 * back. Written-out dates ("14 Oct 18:30"), the CSV export and the API don't use it:
 * they stay as they are, and ISO 8601.
 */
enum DateFormat: string
{
    case DayMonthYear = 'dd/mm/yyyy';
    case YearMonthDay = 'yyyy-mm-dd';
    case MonthDayYear = 'mm/dd/yyyy';

    /** The years a date can be in; anything else is a mistyped year. */
    public const MIN_YEAR = 2000;

    public const MAX_YEAR = 2099;

    /**
     * The date in this format: 19/12/2026, 2026-12-19 or 12/19/2026.
     */
    public function format(DateTimeInterface $date): string
    {
        return $this->fromIso($date->format('Y-m-d'));
    }

    /**
     * The typed date as an ISO date (Y-m-d), or null when it isn't a real date in this
     * format. Day and month may have one digit ("1/2/2026"), the year has four, and the
     * parts are separated by "/", "-" or "." (number pads often have no "/"), or not at
     * all ("19122026"). An ISO date ("2026-12-19") is accepted in every format, since a
     * four-digit year first can't be mistaken. Surrounding spaces are ignored; dates that
     * don't exist, like 31/02/2026, are rejected, and so is a year outside MIN_YEAR to
     * MAX_YEAR: no bet is from 0202, and a chart would draw every month since.
     */
    public function parse(string $input): ?string
    {
        $input = trim($input);

        $isIso = preg_match('/^\d{4}-\d{2}-\d{2}$/', $input) === 1;

        if ($this === self::YearMonthDay || $isIso) {
            $yearFirst = preg_match('/^(?|(\d{4})[\/.-](\d{1,2})[\/.-](\d{1,2})|(\d{4})(\d{2})(\d{2}))$/', $input, $matches) === 1;

            return $yearFirst ? self::isoDate((int) $matches[1], (int) $matches[2], (int) $matches[3]) : null;
        }

        // Day and month first: with separators, or eight digits without.
        if (preg_match('/^(?|(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})|(\d{2})(\d{2})(\d{4}))$/', $input, $matches) !== 1) {
            return null;
        }

        [$first, $second, $year] = [(int) $matches[1], (int) $matches[2], (int) $matches[3]];

        return $this === self::DayMonthYear
            ? self::isoDate($year, $second, $first)
            : self::isoDate($year, $first, $second);
    }

    /**
     * The typed date as an ISO date (Y-m-d), for a value that has passed validation.
     *
     * @throws InvalidArgumentException when it isn't a date in this format
     */
    public function toIso(string $input): string
    {
        return $this->parse($input) ?? throw new InvalidArgumentException("\"{$input}\" is not a date ({$this->value}).");
    }

    /**
     * A typed date rewritten in this format ("1/2/2026" → "01/02/2026"), or as typed,
     * trimmed, when it isn't a date, for validation to reject.
     */
    public function normalize(string $input): string
    {
        $date = $this->parse($input);

        return $date === null ? trim($input) : $this->fromIso($date);
    }

    /**
     * The day an ISO date (Y-m-d) in a URL names, or null when it isn't one: what parse()
     * rejects is no limit.
     */
    public static function isoDay(string $value): ?CarbonImmutable
    {
        return self::YearMonthDay->parse($value) === $value ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
    }

    /**
     * An ISO date (Y-m-d) in this format.
     */
    public function fromIso(string $date): string
    {
        [$year, $month, $day] = explode('-', $date);

        return match ($this) {
            self::DayMonthYear => "{$day}/{$month}/{$year}",
            self::YearMonthDay => "{$year}-{$month}-{$day}",
            self::MonthDayYear => "{$month}/{$day}/{$year}",
        };
    }

    private static function isoDate(int $year, int $month, int $day): ?string
    {
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
