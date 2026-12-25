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
     * @param  list<array{length: int, name: string, times: string, isLongest: bool, bar: array{top: string, height: string, tone: 'profit'|'loss'|'even'|'count'|'marked', isDown: bool, isClipped: bool}|null}>  $runs  one per length, left to right; a length that never happened has no bar
     */
    private function __construct(
        public string $longest,
        public array $ticks,
        public array $runs,
    ) {}

    /**
     * The chart for the counts by length, or null without losses.
     *
     * @param  array<int, int>  $counts  every length from 1 to the longest, see StatisticsCalculator::losingRuns()
     */
    public static function fromCounts(array $counts): ?self
    {
        if ($counts === []) {
            return null;
        }

        $bars = Bars::counts(array_values($counts), [...array_fill(0, count($counts) - 1, 'count'), 'marked']);
        $runs = [];

        foreach ($counts as $length => $count) {
            $runs[] = [
                'length' => $length,
                'name' => $length.' '.Str::plural('loss', $length).($length === 1 ? '' : ' in a row'),
                'times' => match ($count) {
                    0 => 'never',
                    1 => 'once',
                    default => number_format($count).' times',
                },
                'isLongest' => $length === count($counts),
                'bar' => $bars->bars[$length - 1],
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
