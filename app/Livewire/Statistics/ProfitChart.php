<?php

namespace App\Livewire\Statistics;

use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\Statistics\Period;
use App\Domain\Statistics\ProfitPoint;
use App\Domain\Statistics\ProfitSeries;
use App\Livewire\Charts\ValueAxis;
use Illuminate\Support\Str;

/**
 * The profit-over-time series as the statistics page draws it: an SVG line from 0 at the
 * start of the first period through the cumulative profit at the end of each period, on
 * a value axis with round steps that always includes 0, and dates under a few of the
 * periods. Each period also has its point (date, cumulative profit and where it sits), for
 * the label shown on hover or tap and the table for screen readers. Coordinates are in a WIDTH × HEIGHT view box the SVG stretches to fit.
 */
final readonly class ProfitChart
{
    public const WIDTH = 1000;

    public const HEIGHT = 260;

    /** The most periods labelled under the chart (the 2nd and 4th are hidden on phones). */
    public const DATE_LABELS = 5;

    /**
     * @param  string  $line  the SVG path of the cumulative profit line
     * @param  string  $area  the SVG path of the area between the line and 0
     * @param  list<array{value: string, y: string, isZero: bool}>  $ticks  the value axis, top to bottom
     * @param  list<array{label: string, left: string, isLast: bool, isMinor: bool}>  $dates  the date axis, left to right
     * @param  list<array{label: string, value: string, left: string, top: string, isRightHalf: bool, isNearTop: bool}>  $points  one per period, left to right: its date, the cumulative profit at its end, and its position as a share of the chart's width and height
     */
    private function __construct(
        public string $caption,
        public string $description,
        public string $line,
        public string $area,
        public array $ticks,
        public array $dates,
        public string $periodHeading,
        public array $points,
    ) {}

    /**
     * The chart for a series, or null when it has no points (nothing settled).
     */
    public static function fromSeries(ProfitSeries $series, Currency $currency): ?self
    {
        $points = $series->points;

        if ($points === []) {
            return null;
        }

        $values = [0, ...array_map(fn (ProfitPoint $point): int => $point->cumulativeProfit, $points)];
        $axis = ValueAxis::covering($values);
        $periods = count($points);
        $coordinates = [];

        foreach ($values as $index => $value) {
            $coordinates[] = ValueAxis::coordinate($index, $periods, self::WIDTH).' '.$axis->y($value, self::HEIGHT);
        }

        $line = 'M'.implode(' L', $coordinates);
        $zero = $axis->y(0, self::HEIGHT);

        $last = $points[$periods - 1];

        return new self(
            caption: "Cumulative, by {$series->period->value} of the event",
            description: "Cumulative profit over {$periods} ".Str::plural($series->period->value, $periods)
                .', ending at '.Money::format($last->cumulativeProfit, $currency, signed: true),
            line: $line,
            area: $line.' L'.self::WIDTH." {$zero} L0 {$zero} Z",
            ticks: $axis->moneyTicks(self::HEIGHT),
            dates: self::dates($series),
            periodHeading: Str::ucfirst($series->period->value),
            points: self::points($series, $currency, $axis),
        );
    }

    /**
     * The points as a table: period and cumulative profit.
     *
     * @return list<list<string>>
     */
    public function tableRows(): array
    {
        return array_map(fn (array $point): array => [$point['label'], $point['value']], $this->points);
    }

    /**
     * Up to DATE_LABELS periods spread evenly from the first to the last, each placed
     * under its point.
     *
     * @return list<array{label: string, left: string, isLast: bool, isMinor: bool}>
     */
    private static function dates(ProfitSeries $series): array
    {
        $periods = count($series->points);
        $gaps = self::DATE_LABELS - 1;
        $dates = [];

        for ($label = 0; $label <= $gaps; $label++) {
            $number = 1 + intdiv(2 * $label * ($periods - 1) + $gaps, 2 * $gaps);

            if (isset($dates[$number])) {
                continue;
            }

            $dates[$number] = [
                'label' => $series->points[$number - 1]->start->format($series->period === Period::Month ? 'M Y' : 'j M'),
                'left' => Percent::format(Decimal::divide((string) $number, (string) $periods)),
                'isLast' => $number === $periods,
                'isMinor' => $label % 2 === 1 && $number !== $periods,
            ];
        }

        return array_values($dates);
    }

    /**
     * Every period's point: its date in full ("19 Oct 2026", "Week of 19 Oct 2026",
     * "October 2026"), its cumulative profit with the symbol, and where it sits. A label
     * in the right half opens to the left of its point and one near the top opens below it,
     * so labels stay inside the chart.
     *
     * @return list<array{label: string, value: string, left: string, top: string, isRightHalf: bool, isNearTop: bool}>
     */
    private static function points(ProfitSeries $series, Currency $currency, ValueAxis $axis): array
    {
        $periods = count($series->points);
        $points = [];

        foreach ($series->points as $index => $point) {
            $number = $index + 1;
            $points[] = [
                'label' => match ($series->period) {
                    Period::Day => $point->start->format('j M Y'),
                    Period::Week => 'Week of '.$point->start->format('j M Y'),
                    Period::Month => $point->start->format('F Y'),
                },
                'value' => Money::format($point->cumulativeProfit, $currency, signed: true),
                'left' => Percent::format(Decimal::divide((string) $number, (string) $periods)),
                'top' => $axis->top($point->cumulativeProfit),
                'isRightHalf' => 2 * $number > $periods,
                'isNearTop' => $axis->isNearTop($point->cumulativeProfit),
            ];
        }

        return $points;
    }
}
