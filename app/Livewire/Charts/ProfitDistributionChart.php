<?php

namespace App\Livewire\Charts;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\Statistics\ProfitBin;
use App\Livewire\Bets\Feedback;

/**
 * How many bets made how much as the Charts page draws it: a bar per band of profit, losses
 * left of the band of bets that made exactly 0 and wins right of it, with a few of the
 * amounts between the bands named under them.
 */
final readonly class ProfitDistributionChart
{
    public const HEIGHT = 200;

    /** The most amounts named under the chart besides 0. */
    public const EDGE_LABELS = 4;

    /**
     * @param  list<array{value: string, y: string, isZero: bool}>  $ticks  the number of bets
     * @param  list<array{name: string, bets: int, betCount: string, profit: Amount, bar: array{top: string, height: string, tone: 'profit'|'loss'|'even'|'count'|'marked', isClipped: bool}|null}>  $bins  left to right; a band without bets has no bar
     * @param  list<array{label: string, left: string}>  $edges  amounts in whole units, left to right
     */
    private function __construct(
        public array $ticks,
        public array $bins,
        public array $edges,
    ) {}

    /**
     * The chart for the bands, or null without any (nothing settled).
     *
     * @param  list<ProfitBin>  $bins  see StatisticsCalculator::profitDistribution()
     */
    public static function fromBins(array $bins, Currency $currency): ?self
    {
        if ($bins === []) {
            return null;
        }

        $bars = Bars::counts(array_column($bins, 'bets'));
        $columns = [];

        foreach ($bins as $index => $bin) {
            $bar = $bars->bars[$index];

            $columns[] = [
                'name' => self::name($bin, $currency),
                'bets' => $bin->bets,
                'betCount' => Feedback::betCount($bin->bets),
                'profit' => Amount::of($bin->profit, $currency, signed: true),
                'bar' => $bar === null ? null : [...$bar, 'tone' => match (true) {
                    $bin->high > 0 => 'profit',
                    $bin->low < 0 => 'marked',
                    default => 'count',
                }],
            ];
        }

        return new self($bars->axis->moneyTicks(self::HEIGHT), $columns, self::edges($bins));
    }

    /**
     * The figures as a table: band, number of bets and what they made together.
     *
     * @return list<list<string>>
     */
    public function tableRows(): array
    {
        return array_map(fn (array $bin): array => [$bin['name'], (string) $bin['bets'], $bin['profit']->text], $this->bins);
    }

    /**
     * "Lost €10–€20", "Lost up to €10", "Made exactly 0", "Won up to €10".
     */
    private static function name(ProfitBin $bin, Currency $currency): string
    {
        if ($bin->low === $bin->high) {
            return 'Made exactly 0';
        }

        $amount = fn (int $edge): string => $currency->withSymbol(Money::formatWholeUnits($edge));
        $near = min(abs($bin->low), abs($bin->high));
        $far = max(abs($bin->low), abs($bin->high));

        return ($bin->high > 0 ? 'Won ' : 'Lost ').($near === 0 ? 'up to '.$amount($far) : $amount($near).'–'.$amount($far));
    }

    /**
     * 0 under the middle of its band, and the outer edges of every band, or of every
     * second, third … one counted from 0, so that there are at most EDGE_LABELS.
     *
     * @param  non-empty-list<ProfitBin>  $bins
     * @return list<array{label: string, left: string}>
     */
    private static function edges(array $bins): array
    {
        $count = count($bins);
        $losses = count(array_filter($bins, fn (ProfitBin $bin): bool => $bin->low < 0));
        $wins = $count - $losses - 1;

        for ($every = 1; intdiv($losses, $every) + intdiv($wins, $every) > self::EDGE_LABELS; $every++);

        $edges = [];

        foreach ($bins as $index => $bin) {
            $number = $index - $losses;

            if ($number % $every === 0) {
                // In half columns: the left edge of a loss, the middle of 0, the right edge of a win.
                $edges[] = [
                    'label' => Money::formatWholeUnits($number < 0 ? $bin->low : $bin->high),
                    'left' => Percent::format(Decimal::divide((string) (2 * $index + 1 + ($number <=> 0)), (string) (2 * $count))),
                ];
            }
        }

        return $edges;
    }
}
