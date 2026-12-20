<?php

namespace App\Livewire\Statistics;

use Carbon\CarbonImmutable;

/**
 * The date ranges the statistics page offers. "Today" is the user's today. The rolling
 * ones end today and include it: "30 days" is today and the 29 days before. "This month"
 * and "This year" also end today; "Last month" and "Last year" are the whole calendar
 * month or year before the current one.
 */
enum DateRange: string
{
    case Today = 'today';
    case Last30Days = '30d';
    case Last90Days = '90d';
    case ThisMonth = 'month';
    case LastMonth = 'last-month';
    case ThisYear = 'year';
    case LastYear = 'last-year';
    case AllTime = 'all';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::Last30Days => '30 days',
            self::Last90Days => '90 days',
            self::ThisMonth => 'This month',
            self::LastMonth => 'Last month',
            self::ThisYear => 'This year',
            self::LastYear => 'Last year',
            self::AllTime => 'All time',
            self::Custom => 'Custom…',
        };
    }

    /**
     * The first and last day of the range (null: no limit). A custom range has its
     * dates chosen by the user, so it has none here.
     *
     * @param  CarbonImmutable  $today  the user's today (see LocalTime::today())
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    public function days(CarbonImmutable $today): array
    {
        $today = $today->startOfDay();

        return match ($this) {
            self::Today => [$today, $today],
            self::Last30Days => [$today->subDays(29), $today],
            self::Last90Days => [$today->subDays(89), $today],
            self::ThisMonth => [$today->startOfMonth(), $today],
            self::LastMonth => [$today->startOfMonth()->subMonthNoOverflow(), $today->startOfMonth()->subDay()],
            self::ThisYear => [$today->startOfYear(), $today],
            self::LastYear => [$today->startOfYear()->subYear(), $today->startOfYear()->subDay()],
            self::AllTime, self::Custom => [null, null],
        };
    }

    /**
     * The days a range covers, for under the range picker: "20 Dec 2026" for one day,
     * "1 – 20 Dec 2026", "31 Aug – 28 Nov 2026", "15 Dec 2025 – 14 Jan 2026", "From …" or
     * "Until …" with one limit, and "All dates" with none.
     */
    public static function describe(?CarbonImmutable $from, ?CarbonImmutable $to): string
    {
        return match (true) {
            $from === null && $to === null => 'All dates',
            $to === null => 'From '.$from->format('j M Y'),
            $from === null => 'Until '.$to->format('j M Y'),
            $from->isSameDay($to) => $to->format('j M Y'),
            $from->isSameMonth($to) => $from->format('j').' – '.$to->format('j M Y'),
            $from->isSameYear($to) => $from->format('j M').' – '.$to->format('j M Y'),
            default => $from->format('j M Y').' – '.$to->format('j M Y'),
        };
    }
}
