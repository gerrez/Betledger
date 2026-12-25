<?php

namespace App\Livewire\Charts;

use Illuminate\Support\Str;

/**
 * How often the user lost 1, 2, 3 … bets in a row as the Charts page draws it: a bar per
 * length, the longest marked.
 */
final readonly class LosingRunsChart
{
    public const HEIGHT = 200;

    /**
     * @param  string  $longest  the longest run in words: "7 losses in a row, once"
     * @param  list<array{value: string, y: string, isZero: bool}>  $ticks
     * @param  list<array{length: int, name: string, times: string, isLongest: bool, bar: array{top: string, height: string, tone: 'count'|'marked', isClipped: bool}|null}>  $runs  one per length, left to right; a length that never happened has no bar
     */
    private function __construct(
        public string $longest,
        public array $ticks,
        public array $runs,
    ) {}

    /**
     * The chart for the counts by length, or null without losses.
     *
     * @param  array<int, int>  $counts  see StatisticsCalculator::losingRuns()
     */
    public static function fromCounts(array $counts): ?self
    {
        if ($counts === []) {
            return null;
        }

        $longest = max(array_keys($counts));
        $bars = Bars::of(array_map(fn (int $count): int => $count * ValueAxis::UNIT, array_values($counts)));
        $runs = [];

        foreach (array_keys($counts) as $index => $length) {
            $count = $counts[$length];
            $bar = $bars->bars[$index];

            $runs[] = [
                'length' => $length,
                'name' => $length.' '.Str::plural('loss', $length).($length === 1 ? '' : ' in a row'),
                'times' => match ($count) {
                    0 => 'never',
                    1 => 'once',
                    default => number_format($count).' times',
                },
                'isLongest' => $length === $longest,
                'bar' => $bar === null || $count === 0 ? null : [...$bar, 'tone' => $length === $longest ? 'marked' : 'count'],
            ];
        }

        $last = $runs[count($runs) - 1];

        return new self("{$last['name']}, {$last['times']}", $bars->axis->moneyTicks(self::HEIGHT), $runs);
    }

    /**
     * The figures as a table: length and how many times.
     *
     * @return list<list<string>>
     */
    public function tableRows(): array
    {
        return array_map(fn (array $run): array => [$run['name'], $run['times']], $this->runs);
    }
}
