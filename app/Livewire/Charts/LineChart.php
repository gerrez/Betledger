<?php

namespace App\Livewire\Charts;

use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\Statistics\Period;
use Carbon\CarbonImmutable;

/**
 * A line of amounts as <x-chart.line> draws it: an SVG line from 0 at the left edge through
 * a value per point, the last at the right edge, on a value axis with round steps that
 * always includes 0, and dates under a few of the points. Each point also has its label,
 * value and position, for the label shown on hover or tap and the table for screen readers.
 * Coordinates are in a WIDTH × HEIGHT view box the SVG stretches to fit.
 */
final readonly class LineChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 260;

    /** The most points labelled under the chart (the 2nd and 4th are hidden where it is narrow). */
    public const DATE_LABELS = 5;

    /**
     * @param  string  $line  the SVG path of the line
     * @param  string  $area  the SVG path of the area between the line and 0
     * @param  list<array{value: string, y: string, isZero: bool}>  $ticks  the value axis, top to bottom
     * @param  list<array{label: string, left: string, isLast: bool, isMinor: bool}>  $dates  the date axis, left to right
     * @param  array{string, string}  $headings  of the table: what a point is and what its value is
     * @param  list<array{label: string, value: string, left: string, top: string, isRightHalf: bool, isNearTop: bool}>  $points  left to right, positions as a share of the chart's width and height
     */
    private function __construct(
        public string $caption,
        public string $description,
        public string $line,
        public string $area,
        public array $ticks,
        public array $dates,
        public array $headings,
        public array $points,
    ) {}

    /**
     * @param  non-empty-list<array{label: string, date: string, value: int}>  $points  label in full, date as under the chart, value in minor units
     * @param  array{string, string}  $headings
     */
    public static function through(array $points, Currency $currency, bool $signed, string $caption, string $description, array $headings): self
    {
        $values = [0, ...array_column($points, 'value')];
        $axis = ValueAxis::covering($values);
        $count = count($points);

        $coordinates = [];

        foreach ($values as $index => $value) {
            $coordinates[] = ValueAxis::coordinate($index, $count, self::WIDTH).' '.$axis->y($value, self::HEIGHT);
        }

        $line = 'M'.implode(' L', $coordinates);
        $zero = $axis->y(0, self::HEIGHT);

        return new self(
            caption: $caption,
            description: $description,
            line: $line,
            area: $line.' L'.self::WIDTH." {$zero} L0 {$zero} Z",
            ticks: $axis->moneyTicks(self::HEIGHT),
            dates: self::dates(array_column($points, 'date')),
            headings: $headings,
            points: self::placed($points, $currency, $signed, $axis),
        );
    }

    /**
     * A period's point for through(): its date in full ("19 Oct 2026", "Week of 19 Oct
     * 2026", "October 2026") and as under the chart ("19 Oct", "Oct 2026").
     *
     * @return array{label: string, date: string, value: int}
     */
    public static function periodPoint(Period $period, CarbonImmutable $start, int $value): array
    {
        return [
            'label' => match ($period) {
                Period::Day => $start->format('j M Y'),
                Period::Week => 'Week of '.$start->format('j M Y'),
                Period::Month => $start->format('F Y'),
            },
            'date' => $start->format($period === Period::Month ? 'M Y' : 'j M'),
            'value' => $value,
        ];
    }

    /**
     * The points as a table: label and value.
     *
     * @return list<list<string>>
     */
    public function tableRows(): array
    {
        return array_map(fn (array $point): array => [$point['label'], $point['value']], $this->points);
    }

    /**
     * Up to DATE_LABELS dates spread evenly from the first to the last, each placed under
     * its point.
     *
     * @param  list<string>  $dates
     * @return list<array{label: string, left: string, isLast: bool, isMinor: bool}>
     */
    private static function dates(array $dates): array
    {
        $count = count($dates);
        $gaps = self::DATE_LABELS - 1;
        $labels = [];

        for ($label = 0; $label <= $gaps; $label++) {
            $number = 1 + intdiv(2 * $label * ($count - 1) + $gaps, 2 * $gaps);

            if (isset($labels[$number])) {
                continue;
            }

            $labels[$number] = [
                'label' => $dates[$number - 1],
                'left' => self::left($number, $count),
                'isLast' => $number === $count,
                'isMinor' => $label % 2 === 1 && $number !== $count,
            ];
        }

        return array_values($labels);
    }

    /**
     * The points where they sit. A label in the right half opens to the left of its point
     * and one near the top opens below it, so labels stay inside the chart.
     *
     * @param  list<array{label: string, date: string, value: int}>  $points
     * @return list<array{label: string, value: string, left: string, top: string, isRightHalf: bool, isNearTop: bool}>
     */
    private static function placed(array $points, Currency $currency, bool $signed, ValueAxis $axis): array
    {
        $count = count($points);

        return array_map(fn (array $point, int $index): array => [
            'label' => $point['label'],
            'value' => Money::format($point['value'], $currency, $signed),
            'left' => self::left($index + 1, $count),
            'top' => $axis->top($point['value']),
            'isRightHalf' => 2 * ($index + 1) > $count,
            'isNearTop' => $axis->isNearTop($point['value']),
        ], $points, array_keys($points));
    }

    private static function left(int $number, int $count): string
    {
        return Percent::format(Decimal::divide((string) $number, (string) $count));
    }
}
