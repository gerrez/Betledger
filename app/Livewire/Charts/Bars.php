<?php

namespace App\Livewire\Charts;

/**
 * The bars of a chart with a column per value, up from 0 for a value above it and down for
 * one below, on a ValueAxis that covers them. With a limit, a bar stops there, so one
 * extreme value doesn't flatten the others; the chart then labels it with its value.
 */
final readonly class Bars
{
    /**
     * @param  list<array{top: string, height: string, tone: 'profit'|'loss'|'even'|'count'|'marked', isClipped: bool}|null>  $bars  one per value, positions as CSS percentages of the chart's height; null without a value
     */
    private function __construct(
        public ValueAxis $axis,
        public array $bars,
    ) {}

    /**
     * @param  list<int|null>  $values  in the axis's units (see ValueAxis); null for a column without a bar
     * @param  int|null  $limit  the furthest from 0, either way, that a bar goes
     */
    public static function of(array $values, ?int $limit = null): self
    {
        $drawn = array_map(fn (?int $value): ?int => $value === null || $limit === null ? $value : max(-$limit, min($limit, $value)), $values);
        $axis = ValueAxis::covering(array_values(array_filter($drawn, fn (?int $value): bool => $value !== null)));

        return new self($axis, array_map(fn (?int $value, ?int $drawnValue): ?array => $drawnValue === null ? null : [
            'top' => $axis->top(max(0, $drawnValue)),
            'height' => $axis->height($drawnValue),
            'tone' => match ($drawnValue <=> 0) {
                1 => 'profit',
                -1 => 'loss',
                0 => 'even',
            },
            'isClipped' => $drawnValue !== $value,
        ], $values, $drawn));
    }

    /**
     * Bars for how often something happened, none for a count of 0. They are neither profit
     * nor loss; the last one can be marked. The axis's moneyTicks() labels the counts.
     *
     * @param  list<int>  $counts
     */
    public static function counts(array $counts, bool $marksLast = false): self
    {
        $bars = self::of(array_map(fn (int $count): ?int => $count === 0 ? null : $count * ValueAxis::UNIT, $counts));
        $last = count($counts) - 1;

        return new self($bars->axis, array_map(
            fn (?array $bar, int $index): ?array => $bar === null ? null : [...$bar, 'tone' => $marksLast && $index === $last ? 'marked' : 'count'],
            $bars->bars,
            array_keys($bars->bars),
        ));
    }
}
