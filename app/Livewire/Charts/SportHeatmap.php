<?php

namespace App\Livewire\Charts;

use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\Statistics\MonthTotals;
use App\Domain\Statistics\SportMonths;
use App\Domain\Statistics\Totals;
use App\Livewire\Statistics\TotalsDisplay;
use Closure;

/**
 * The Charts page's month × sport table: a row per sport, a column per month and a row
 * for all bets, each cell a profit (in whole units) or ROI. A sport's cell is shaded in
 * LEVELS steps, deeper the bigger the amount: profit against the biggest in the table,
 * ROI against MonthlyChart::ROI_LIMIT, beyond which it is as deep as it gets.
 */
final readonly class SportHeatmap
{
    public const LEVELS = 5;

    /**
     * @param  list<array{key: string, label: string, year: string|null, name: string}>  $months  left to right; `year` is set where the heading names it
     * @param  list<array{key: string, name: string, cells: list<array{text: string, tone: 'profit'|'loss'|'even', level: int, bets: int, href: string|null}|null>}>  $sports  a cell per month, null without bets
     * @param  list<array{text: string, tone: 'profit'|'loss'|'even', level: int, bets: int, href: string|null}|null>  $all  all bets, never shaded
     * @param  int  $longestText  the characters of the widest cell, which the columns must hold
     */
    private function __construct(
        public bool $showsRoi,
        public array $months,
        public array $sports,
        public array $all,
        public int $longestText,
    ) {}

    /**
     * Null without any month (nothing settled).
     *
     * @param  list<SportMonths>  $sports  in row order
     * @param  list<MonthTotals>  $months  consecutive, the columns and the totals of all bets
     * @param  Closure(string, int|null): (string|null)  $link  the page with a cell's bets, by month ("2026-11") and sport id (null for all bets); null for a cell that can't be linked
     */
    public static function of(array $sports, array $months, bool $showsRoi, Closure $link): ?self
    {
        if ($months === []) {
            return null;
        }

        $limit = $showsRoi ? MonthlyChart::ROI_LIMIT : self::biggestProfit($sports);
        $columns = [];
        $all = [];

        foreach ($months as $index => $month) {
            $key = $month->start->format('Y-m');
            $columns[] = [
                'key' => $key,
                'label' => $month->start->format('M'),
                'year' => $index === 0 || $index === count($months) - 1 || $month->start->month === 1 ? $month->start->format('Y') : null,
                'name' => $month->start->format('F Y'),
            ];
            $all[] = $month->totals->settledBets === 0 ? null : self::cell($month->totals, $showsRoi, 0, $link($key, null));
        }

        $rows = [];

        foreach ($sports as $sport) {
            $sportId = (int) $sport->sport->key;
            $cells = [];

            foreach ($columns as $column) {
                $totals = $sport->months[$column['key']] ?? null;
                $cells[] = $totals === null ? null : self::cell($totals, $showsRoi, $limit, $link($column['key'], $sportId));
            }

            $rows[] = ['key' => (string) $sportId, 'name' => (string) $sport->sport->label, 'cells' => $cells];
        }

        $texts = array_column(array_filter(array_merge($all, ...array_column($rows, 'cells'))), 'text');

        return new self($showsRoi, $columns, $rows, $all, max(array_map(mb_strlen(...), $texts)));
    }

    /**
     * @param  int  $limit  the value (minor units, or hundredths of a percent) of the deepest shade; 0 for none
     * @return array{text: string, tone: 'profit'|'loss'|'even', level: int, bets: int, href: string|null}
     */
    private static function cell(Totals $totals, bool $showsRoi, int $limit, ?string $href): array
    {
        if ($showsRoi) {
            $value = $totals->roi === null ? 0 : Decimal::toInteger(Decimal::multiply($totals->roi, '10000'));
            $text = $totals->roi === null ? TotalsDisplay::NONE : Percent::format($totals->roi, signed: true, places: 0);
        } else {
            $value = $totals->profit;
            $text = Money::formatWholeUnits($totals->profit, signed: true);
        }

        // The tone of the figure as shown, so one that rounds to 0 isn't coloured.
        $tone = match (true) {
            str_starts_with($text, '+') => 'profit',
            str_starts_with($text, Money::MINUS) => 'loss',
            default => 'even',
        };
        $level = $tone === 'even' || $limit === 0 ? 0 : min(self::LEVELS, intdiv(self::LEVELS * abs($value) + $limit - 1, $limit));

        return ['text' => $text, 'tone' => $tone, 'level' => $level, 'bets' => $totals->settledBets, 'href' => $href];
    }

    /**
     * @param  list<SportMonths>  $sports
     */
    private static function biggestProfit(array $sports): int
    {
        $biggest = 0;

        foreach ($sports as $sport) {
            foreach ($sport->months as $totals) {
                $biggest = max($biggest, abs($totals->profit));
            }
        }

        return $biggest;
    }
}
