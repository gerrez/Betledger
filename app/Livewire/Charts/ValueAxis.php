<?php

namespace App\Livewire\Charts;

use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\RoundStep;
use Closure;

/**
 * The value axis of a chart: about STEPS round steps that cover the values and include 0,
 * unless the chart asks for one that fits the values. Values are integers in which UNIT is
 * one whole unit of the axis: money in minor units (100 = 1 euro) or percentages in
 * hundredths (100 = 1 %). Positions come as a share of the chart's height, or as a
 * coordinate in an SVG view box of a given height.
 */
final readonly class ValueAxis
{
    /** The number of steps the axis aims for. */
    public const STEPS = 4;

    /** What one whole unit is in the values; the axis never steps by less. */
    public const UNIT = RoundStep::UNIT;

    private function __construct(
        public int $top,
        public int $bottom,
        public int $step,
    ) {}

    /**
     * @param  list<int>  $values
     */
    public static function covering(array $values): self
    {
        return self::between(min([0, ...$values]), max([0, ...$values]));
    }

    /**
     * An axis that only covers the values, so that small changes of a large amount show. It
     * may leave 0 out (see includesZero()); values that are all the same still get one from 0.
     *
     * @param  non-empty-list<int>  $values
     */
    public static function fitting(array $values): self
    {
        $lowest = min($values);
        $highest = max($values);

        return $lowest === $highest ? self::covering($values) : self::between($lowest, $highest);
    }

    private static function between(int $lowest, int $highest): self
    {
        $step = RoundStep::smallest(fn (int $step): bool => $step * self::STEPS >= $highest - $lowest);
        $bottom = self::floorToStep($lowest, $step);
        $top = -self::floorToStep(-$highest, $step);

        return new self($top === $bottom ? $bottom + self::STEPS * $step : $top, $bottom, $step);
    }

    public function includesZero(): bool
    {
        return $this->bottom <= 0 && $this->top >= 0;
    }

    /**
     * A fraction ("0.057") as a value of an axis of percentages, in hundredths of a percent.
     */
    public static function percentage(string $fraction): int
    {
        return Decimal::toInteger(Decimal::multiply($fraction, (string) (100 * self::UNIT)));
    }

    /**
     * The value's coordinate from the top in a view box of the height.
     */
    public function y(int $value, int $height): string
    {
        return self::coordinate($this->top - $value, $this->top - $this->bottom, $height);
    }

    /**
     * How far from the top the value is, as a CSS percentage of the chart's height.
     */
    public function top(int $value): string
    {
        return $this->share($this->top - $value);
    }

    /**
     * How high a bar from 0 to the value is, as a CSS percentage of the chart's height.
     */
    public function height(int $value): string
    {
        return $this->share(abs($value));
    }

    /**
     * Whether the value is in the top quarter, where a label above it would leave the chart.
     */
    public function isNearTop(int $value): bool
    {
        return 4 * ($this->top - $value) < $this->top - $this->bottom;
    }

    /**
     * The steps from top to bottom, labelled in whole units of a currency without its
     * symbol ("1,000").
     *
     * @return list<array{value: string, y: string, isZero: bool}>
     */
    public function moneyTicks(int $height): array
    {
        return $this->ticks($height, fn (int $value): string => Money::formatWholeUnits($value));
    }

    /**
     * The steps from top to bottom, labelled as whole percentages ("−20%").
     *
     * @return list<array{value: string, y: string, isZero: bool}>
     */
    public function percentTicks(int $height): array
    {
        return $this->ticks($height, fn (int $value): string => Percent::format(Decimal::divide((string) $value, (string) (100 * self::UNIT)), places: 0));
    }

    /**
     * The share numerator ÷ denominator of a length, rounded to one decimal place.
     */
    public static function coordinate(int $numerator, int $denominator, int $length): string
    {
        return Decimal::normalize(Decimal::round(Decimal::divide(Decimal::multiply((string) $numerator, (string) $length), (string) $denominator), 1));
    }

    /**
     * @param  Closure(int): string  $label
     * @return list<array{value: string, y: string, isZero: bool}>
     */
    private function ticks(int $height, Closure $label): array
    {
        $ticks = [];

        for ($value = $this->top; $value >= $this->bottom; $value -= $this->step) {
            $ticks[] = ['value' => $label($value), 'y' => $this->y($value, $height), 'isZero' => $value === 0];
        }

        return $ticks;
    }

    private function share(int $length): string
    {
        return Percent::format(Decimal::divide((string) $length, (string) ($this->top - $this->bottom)));
    }

    private static function floorToStep(int $value, int $step): int
    {
        return intdiv($value, $step) * $step - ($value % $step < 0 ? $step : 0);
    }
}
