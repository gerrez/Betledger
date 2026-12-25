<?php

namespace App\Livewire\Charts;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\Percent;
use App\Domain\Statistics\MonthTotals;
use App\Domain\Statistics\Totals;
use App\Livewire\Bets\Feedback;
use App\Livewire\Statistics\TotalsDisplay;
use Closure;

/**
 * Profit and ROI per month as the Charts page draws them: two bar charts above each other
 * that share their months, each on an axis of its own. ROI bars stop at ROI_LIMIT, and
 * months with fewer than FEW_BETS bets are faded, since one long shot can decide them.
 */
final readonly class MonthlyChart
{
    public const PROFIT_HEIGHT = 200;

    public const ROI_HEIGHT = 140;

    /** The furthest an ROI bar goes either way, in hundredths of a percent: 50 %. */
    public const ROI_LIMIT = 5000;

    public const FEW_BETS = 10;

    /**
     * @param  list<array{value: string, y: string, isZero: bool}>  $profitTicks
     * @param  list<array{value: string, y: string, isZero: bool}>  $roiTicks
     * @param  list<array{key: string, label: string, year: string|null, name: string, bets: int, betCount: string, isFaded: bool, href: string|null, profit: Amount, roi: string, roiTone: 'profit'|'loss'|'even', profitBar: array{top: string, height: string, tone: 'profit'|'loss'|'even', isClipped: bool}|null, roiBar: array{top: string, height: string, tone: 'profit'|'loss'|'even', isClipped: bool}|null, clippedRoi: string|null}>  $months  left to right; a month without bets has no bars and no link, and `year` is set where the axis names it
     */
    private function __construct(
        public string $description,
        public array $profitTicks,
        public array $roiTicks,
        public array $months,
        public bool $hasFadedMonths,
        public bool $hasClippedRoi,
    ) {}

    /**
     * The chart for a list of consecutive months, or null without any (nothing settled).
     *
     * @param  list<MonthTotals>  $months
     * @param  Closure(string): string  $link  the page with a month's bets, by the month ("2026-11")
     */
    public static function fromMonths(array $months, Currency $currency, Closure $link): ?self
    {
        if ($months === []) {
            return null;
        }

        $profits = Bars::of(array_map(fn (MonthTotals $month): ?int => $month->totals->settledBets === 0 ? null : $month->totals->profit, $months));
        $rois = Bars::of(array_map(fn (MonthTotals $month): ?int => self::roi($month->totals), $months), self::ROI_LIMIT);
        $columns = [];

        foreach ($months as $index => $month) {
            $totals = TotalsDisplay::fromTotals($month->totals, $currency);
            $isEmpty = $totals->settledBets === 0;
            $roiBar = $rois->bars[$index];

            $columns[] = [
                ...self::heading($months, $index),
                'bets' => $totals->settledBets,
                'betCount' => Feedback::betCount($totals->settledBets),
                'isFaded' => ! $isEmpty && $totals->settledBets < self::FEW_BETS,
                'href' => $isEmpty ? null : $link($month->start->format('Y-m')),
                'profit' => $totals->profit,
                'roi' => $totals->roi,
                'roiTone' => $totals->roiTone,
                'profitBar' => $profits->bars[$index],
                'roiBar' => $roiBar,
                'clippedRoi' => ($roiBar['isClipped'] ?? false) ? Percent::format((string) $month->totals->roi, signed: true, places: 0) : null,
            ];
        }

        $first = $columns[0]['name'];
        $last = $columns[count($columns) - 1]['name'];

        return new self(
            description: $first === $last ? "in {$first}" : "per month from {$first} to {$last}",
            profitTicks: $profits->axis->moneyTicks(self::PROFIT_HEIGHT),
            roiTicks: $rois->axis->percentTicks(self::ROI_HEIGHT),
            months: $columns,
            hasFadedMonths: in_array(true, array_column($columns, 'isFaded'), true),
            hasClippedRoi: array_filter(array_column($columns, 'clippedRoi')) !== [],
        );
    }

    /**
     * What a month's column is called, on every chart by month: the year is named under
     * the first and last month and under January.
     *
     * @param  list<MonthTotals>  $months
     * @return array{key: string, label: string, year: string|null, name: string}
     */
    public static function heading(array $months, int $index): array
    {
        $start = $months[$index]->start;

        return [
            'key' => $start->format('Y-m'),
            'label' => $start->format('M'),
            'year' => $index === 0 || $index === count($months) - 1 || $start->month === 1 ? $start->format('Y') : null,
            'name' => $start->format('F Y'),
        ];
    }

    /**
     * The figures as a table: month, profit, ROI and settled bets.
     *
     * @return list<list<string>>
     */
    public function tableRows(): array
    {
        return array_map(fn (array $month): array => $month['bets'] === 0
            ? [$month['name'], TotalsDisplay::NONE, TotalsDisplay::NONE, '0']
            : [$month['name'], $month['profit']->text, $month['roi'], (string) $month['bets']], $this->months);
    }

    /**
     * The ROI in hundredths of a percent; null without turnover.
     */
    public static function roi(Totals $totals): ?int
    {
        return $totals->roi === null ? null : Decimal::toInteger(Decimal::multiply($totals->roi, '10000'));
    }
}
