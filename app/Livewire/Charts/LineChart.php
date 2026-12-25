<?php

namespace App\Livewire\Charts;

use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\Statistics\Period;
use Carbon\CarbonImmutable;

/**
 * A line of amounts or percentages as <x-chart.line> draws it: an SVG line from a starting
 * value on the left edge through a value per point, the last at the right edge, on a value
 * axis with round steps, and dates under a few of the points. A point also has its label,
 * value and position, for the label shown on hover or tap and the table for screen readers,
 * and may have marks: what happened there, drawn as a triangle that points up or down, with
 * its amount in the label and in words in the table. It may also have notes, short lines of
 * text in the label and in the table. The line goes through every point, but
 * of more than MAX_LABELLED only that many, evenly spread, have those. Coordinates are in a
 * WIDTH × HEIGHT view box the SVG stretches to fit.
 */
final readonly class LineChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 260;

    /** The most points labelled under the chart (the 2nd and 4th are hidden where it is narrow). */
    public const DATE_LABELS = 5;

    /** The most points with a label and a table row: more would be too close to point at. */
    public const MAX_LABELLED = 250;

    /**
     * @param  string  $line  the SVG path of the line
     * @param  string|null  $area  the SVG path of the area between the line and 0; null when 0 isn't on the axis
     * @param  list<array{value: string, y: string, isZero: bool}>  $ticks  the value axis, top to bottom
     * @param  list<array{label: string, left: string, isLast: bool, isMinor: bool}>  $dates  the date axis, left to right
     * @param  array{0: string, 1: string, 2?: string}  $headings  of the table: what a point is, what its value is and, for a chart with marks or notes, what those are
     * @param  list<array{label: string, value: string, left: string, top: string, isRightHalf: bool, isNearTop: bool, marks: list<array{isUp: bool, amount: string, text: string}>, notes: list<string>}>  $points  those with a label, left to right, positions as a share of the chart's width and height
     */
    private function __construct(
        public string $caption,
        public string $description,
        public string $line,
        public ?string $area,
        public array $ticks,
        public array $dates,
        public array $headings,
        public array $points,
    ) {}

    /**
     * @param  non-empty-list<array{label: string, date: string, value: int, text: string, marks?: list<array{isUp: bool, amount: string, text: string}>, notes?: list<string>}>  $points  label in full, date as under the chart, value in the axis's units (see ValueAxis) and as text
     * @param  array{0: string, 1: string, 2?: string}  $headings
     * @param  int|null  $start  the value before the first point; null when there was none, so the line starts at the first point
     * @param  bool  $isPercentage  whether the values are percentages instead of money
     * @param  bool  $fitsValues  whether the axis may leave 0 out to fit the values
     */
    public static function through(array $points, string $caption, string $description, array $headings, ?int $start = 0, bool $isPercentage = false, bool $fitsValues = false): self
    {
        $values = array_column($points, 'value');
        $axis = $fitsValues ? ValueAxis::fitting([$start ?? $values[0], ...$values]) : ValueAxis::covering([$start ?? 0, ...$values]);
        $count = count($points);

        // A line needs two ends: a single point without a start is one to itself, a dot.
        $first = $start === null ? ValueAxis::coordinate(1, $count, self::WIDTH) : '0';
        $coordinates = [$first.' '.$axis->y($start ?? $values[0], self::HEIGHT)];

        foreach ($values as $index => $value) {
            $coordinates[] = ValueAxis::coordinate($index + 1, $count, self::WIDTH).' '.$axis->y($value, self::HEIGHT);
        }

        $line = 'M'.implode(' L', $coordinates);
        $zero = $axis->includesZero() ? $axis->y(0, self::HEIGHT) : null;

        return new self(
            caption: $caption,
            description: $description,
            line: $line,
            area: $zero === null ? null : $line.' L'.self::WIDTH." {$zero} L{$first} {$zero} Z",
            ticks: $isPercentage ? $axis->percentTicks(self::HEIGHT) : $axis->moneyTicks(self::HEIGHT),
            dates: self::dates(array_column($points, 'date')),
            headings: $headings,
            points: self::placed($points, $axis),
        );
    }

    /**
     * A period's point for through(): its date in full ("19 Oct 2026", "Week of 19 Oct
     * 2026", "October 2026") and as under the chart ("19 Oct", "Oct 2026"), and its amount,
     * signed unless it is a balance.
     *
     * @return array{label: string, date: string, value: int, text: string}
     */
    public static function periodPoint(Period $period, CarbonImmutable $start, int $value, Currency $currency, bool $signed = true): array
    {
        return [
            'label' => match ($period) {
                Period::Day => $start->format('j M Y'),
                Period::Week => 'Week of '.$start->format('j M Y'),
                Period::Month => $start->format('F Y'),
            },
            'date' => $start->format($period === Period::Month ? 'M Y' : 'j M'),
            'value' => $value,
            'text' => Money::format($value, $currency, $signed),
        ];
    }

    /**
     * The points as a table: label, value and, for a chart with marks or notes, what those say.
     *
     * @return list<list<string>>
     */
    public function tableRows(): array
    {
        $hasThird = isset($this->headings[2]);

        return array_map(function (array $point) use ($hasThird): array {
            $extra = [...array_column($point['marks'], 'text'), ...$point['notes']];

            return [
                $point['label'],
                $point['value'],
                ...($hasThird ? [$extra === [] ? 'None' : implode(', ', $extra)] : []),
            ];
        }, $this->points);
    }

    /**
     * Up to DATE_LABELS dates spread evenly from the first to the last, each placed under
     * its point, leaving out one that repeats the date before it.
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

            if (isset($labels[$number]) || ($labels !== [] && end($labels)['label'] === $dates[$number - 1])) {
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
     * The points that get a label, where they sit. A label in the right half opens to the
     * left of its point and one near the top opens below it, so labels stay inside the chart.
     *
     * @param  non-empty-list<array{label: string, date: string, value: int, text: string, marks?: list<array{isUp: bool, amount: string, text: string}>, notes?: list<string>}>  $points
     * @return list<array{label: string, value: string, left: string, top: string, isRightHalf: bool, isNearTop: bool, marks: list<array{isUp: bool, amount: string, text: string}>, notes: list<string>}>
     */
    private static function placed(array $points, ValueAxis $axis): array
    {
        $count = count($points);
        $labelled = min($count, self::MAX_LABELLED);
        $placed = [];

        for ($label = 1; $label <= $labelled; $label++) {
            $number = intdiv($label * $count, $labelled);
            $point = $points[$number - 1];

            $placed[] = [
                'label' => $point['label'],
                'value' => $point['text'],
                'left' => self::left($number, $count),
                'top' => $axis->top($point['value']),
                'isRightHalf' => 2 * $number > $count,
                'isNearTop' => $axis->isNearTop($point['value']),
                'marks' => $point['marks'] ?? [],
                'notes' => $point['notes'] ?? [],
            ];
        }

        return $placed;
    }

    private static function left(int $number, int $count): string
    {
        return Percent::format(Decimal::divide((string) $number, (string) $count));
    }
}
