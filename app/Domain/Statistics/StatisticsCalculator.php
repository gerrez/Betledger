<?php

namespace App\Domain\Statistics;

use App\Domain\Decimal;
use App\Domain\RoundStep;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Statistics rules from docs/spec.md over bets already reduced to BetFigures (in the
 * base currency, filtered): totals, breakdowns, odds bands, profit over time, risk
 * figures, the drawdowns and losing runs behind them, form over the last bets and the
 * spread of profit per bet.
 */
final class StatisticsCalculator
{
    /** The most bands of profitDistribution(), the one at 0 included. */
    public const MAX_PROFIT_BINS = 15;

    /**
     * @param  list<BetFigures>  $bets
     */
    public function totals(array $bets): Totals
    {
        $settled = array_values(array_filter($bets, fn (BetFigures $bet): bool => $bet->isSettled()));
        $open = array_values(array_filter($bets, fn (BetFigures $bet): bool => ! $bet->isSettled()));
        $clvs = array_values(array_filter(array_map(fn (BetFigures $bet): ?string => $bet->clv, $settled), fn (?string $clv): bool => $clv !== null));

        $turnover = $this->sumOfStakes(array_filter($settled, fn (BetFigures $bet): bool => ! $bet->isFreeBet));
        $profit = array_sum(array_map(fn (BetFigures $bet): int => $bet->profit ?? 0, $settled));
        $decided = array_values(array_filter($settled, fn (BetFigures $bet): bool => $bet->isWin() || $bet->isLoss()));
        $winners = count(array_filter($decided, fn (BetFigures $bet): bool => $bet->isWin()));
        $losers = count($decided) - $winners;
        $settledOdds = array_map(fn (BetFigures $bet): string => $bet->totalOdds, $settled);
        $beatClose = count(array_filter($clvs, fn (string $clv): bool => Decimal::compare($clv, '0') > 0));

        return new Totals(
            settledBets: count($settled),
            openBets: count($open),
            turnover: $turnover,
            profit: $profit,
            roi: $this->ratio($profit, $turnover),
            strikeRate: $this->ratio($winners, $winners + $losers),
            winningBets: $winners,
            losingBets: $losers,
            breakEvenStrikeRate: $this->mean(array_map(fn (BetFigures $bet): string => Decimal::divide('1', $bet->totalOdds), $decided)),
            averageOdds: $this->mean($settledOdds),
            medianOdds: $this->median($settledOdds),
            averageClv: $this->mean($clvs),
            clvBets: count($clvs),
            beatCloseBets: $beatClose,
            beatCloseRate: $this->ratio($beatClose, count($clvs)),
            openStake: $this->sumOfStakes(array_filter($open, fn (BetFigures $bet): bool => ! $bet->isFreeBet)),
        );
    }

    /**
     * The totals per value of the dimension. An accumulator counts under every distinct
     * value its selections have, a bet with several tags under each tag.
     *
     * Unsorted, rows come in the dimension's own order: months newest first, weekdays
     * Monday to Sunday, other dimensions most settled bets first (then by label), with
     * the bets without a value last. Sorted by a column, rows go by its value, ascending
     * or descending, the "none" row among them; rows without a value for the column come
     * last, and ties keep the dimension's order of values (label, month, weekday).
     *
     * @param  list<BetFigures>  $bets
     * @return list<BreakdownRow>
     */
    public function breakdown(array $bets, Dimension $dimension, ?BreakdownSort $sort = null, bool $ascending = false): array
    {
        /** @var array<int|string, array{group: Group, bets: list<BetFigures>}> $groups */
        $groups = [];

        foreach ($bets as $bet) {
            foreach ($bet->groupsIn($dimension) as $group) {
                $groups[$group->key ?? ''] ??= ['group' => $group, 'bets' => []];
                $groups[$group->key ?? '']['bets'][] = $bet;
            }
        }

        $rows = array_map(fn (array $entry): BreakdownRow => new BreakdownRow($entry['group'], $this->totals($entry['bets'])), array_values($groups));

        usort($rows, fn (BreakdownRow $a, BreakdownRow $b): int => match (true) {
            $sort !== null => $this->bySortedColumn($a, $b, $sort, $ascending) ?: $this->byValue($a->group, $b->group, $dimension),
            $dimension->isCalendar() => $this->byValue($a->group, $b->group, $dimension),
            default => [$a->group->isNone(), $b->totals->settledBets] <=> [$b->group->isNone(), $a->totals->settledBets]
                ?: $this->byValue($a->group, $b->group, $dimension),
        });

        return $rows;
    }

    /**
     * Rows by the column's value in the direction; a row without a value after one with.
     */
    private function bySortedColumn(BreakdownRow $a, BreakdownRow $b, BreakdownSort $sort, bool $ascending): int
    {
        $first = $sort->valueOf($a->totals);
        $second = $sort->valueOf($b->totals);

        if ($first === null || $second === null) {
            return ($first === null) <=> ($second === null);
        }

        return $ascending ? $sort->compare($first, $second) : $sort->compare($second, $first);
    }

    /**
     * The dimension's own order of values: months newest first, weekdays Monday to
     * Sunday, names by label ignoring case; none last.
     */
    private function byValue(Group $a, Group $b, Dimension $dimension): int
    {
        return match ($dimension) {
            Dimension::Month => [$a->isNone(), $b->key] <=> [$b->isNone(), $a->key],
            Dimension::Weekday => [$a->isNone(), $a->key] <=> [$b->isNone(), $b->key],
            default => [$a->isNone(), mb_strtolower($a->label ?? '')] <=> [$b->isNone(), mb_strtolower($b->label ?? '')],
        };
    }

    /**
     * The totals per band of total odds, every band in order, also the empty ones.
     *
     * @param  list<BetFigures>  $bets
     * @return list<OddsBandRow>
     */
    public function oddsBands(array $bets): array
    {
        /** @var array<string, list<BetFigures>> $byBand */
        $byBand = [];

        foreach ($bets as $bet) {
            $byBand[OddsBand::forOdds($bet->totalOdds)->value][] = $bet;
        }

        return array_map(fn (OddsBand $band): OddsBandRow => new OddsBandRow($band, $this->totals($byBand[$band->value] ?? [])), OddsBand::cases());
    }

    /**
     * The totals of the settled bets per month of their event date, oldest first: every
     * month from the first with such bets to the last, those in between without any too.
     *
     * @param  list<BetFigures>  $bets
     * @return list<MonthTotals>
     */
    public function monthly(array $bets): array
    {
        $totals = [];

        foreach ($this->breakdown(array_values(array_filter($bets, fn (BetFigures $bet): bool => $bet->isSettled())), Dimension::Month) as $row) {
            $totals[(string) $row->group->key] = $row->totals;
        }

        if ($totals === []) {
            return [];
        }

        $last = CarbonImmutable::parse(max(array_keys($totals)).'-01');
        $months = [];

        for ($start = CarbonImmutable::parse(min(array_keys($totals)).'-01'); $start->lessThanOrEqualTo($last); $start = Period::Month->next($start)) {
            $months[] = new MonthTotals($start, $totals[$start->format('Y-m')] ?? $this->totals([]));
        }

        return $months;
    }

    /**
     * The totals of the settled bets per sport and month of their event date, the sports
     * in the order of the breakdown by sport (most bets first). An accumulator counts
     * under each of its sports.
     *
     * @param  list<BetFigures>  $bets
     * @return list<SportMonths>
     */
    public function sportsByMonth(array $bets): array
    {
        $settled = array_values(array_filter($bets, fn (BetFigures $bet): bool => $bet->isSettled()));
        $byMonth = [];

        foreach ($settled as $bet) {
            $byMonth[$bet->groupsIn(Dimension::Month)[0]->key][] = $bet;
        }

        $totals = [];

        foreach ($byMonth as $month => $monthBets) {
            foreach ($this->breakdown($monthBets, Dimension::Sport) as $row) {
                $totals[$row->group->key ?? ''][$month] = $row->totals;
            }
        }

        return array_map(
            fn (BreakdownRow $row): SportMonths => new SportMonths($row->group, $totals[$row->group->key ?? '']),
            $this->breakdown($settled, Dimension::Sport),
        );
    }

    /**
     * Cumulative profit of the settled bets by event date (`BetFigures::$eventAt`), one
     * point per period (empty ones included) from the start of the range, or the first
     * settled bet, to its end, or the last settled bet. The period follows from the range unless given.
     * No settled bets, no points.
     *
     * @param  list<BetFigures>  $bets
     */
    public function profitOverTime(array $bets, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, ?Period $period = null): ProfitSeries
    {
        /** @var array<string, int> $profitByDay profit per event day, earliest first */
        $profitByDay = [];
        $betsByDay = [];

        foreach ($bets as $bet) {
            if ($bet->isSettled()) {
                $day = ($bet->eventAt ?? throw new InvalidArgumentException('Profit over time needs the event date of every settled bet.'))->toDateString();
                $profitByDay[$day] = ($profitByDay[$day] ?? 0) + ($bet->profit ?? 0);
                $betsByDay[$day] = ($betsByDay[$day] ?? 0) + 1;
            }
        }

        ksort($profitByDay);
        $days = array_keys($profitByDay);
        $from = $this->earliest($from, $days === [] ? null : CarbonImmutable::parse($days[0]));
        $to = $this->latest($to, $days === [] ? null : CarbonImmutable::parse($days[count($days) - 1]));
        $period ??= $from !== null && $to !== null ? Period::forRange($from, $to) : Period::Day;

        if ($from === null || $to === null || $days === []) {
            return new ProfitSeries($period, []);
        }

        $profitByPeriod = [];
        $betsByPeriod = [];

        foreach ($profitByDay as $day => $profit) {
            $start = $period->start(CarbonImmutable::parse($day))->toDateString();
            $profitByPeriod[$start] = ($profitByPeriod[$start] ?? 0) + $profit;
            $betsByPeriod[$start] = ($betsByPeriod[$start] ?? 0) + $betsByDay[$day];
        }

        $points = [];
        $cumulative = 0;

        for ($start = $period->start($from); $start->lessThanOrEqualTo($to); $start = $period->next($start)) {
            $profit = $profitByPeriod[$start->toDateString()] ?? 0;
            $cumulative += $profit;
            $points[] = new ProfitPoint($start, $profit, $cumulative, $betsByPeriod[$start->toDateString()] ?? 0);
        }

        return new ProfitSeries($period, $points);
    }

    /**
     * Drawdowns, streaks, the biggest win and loss and the average stake of the settled
     * bets, taken in event order (`BetFigures::$eventAt`, ties by bet id). Free bets
     * count when they are in the set; open bets don't count.
     *
     * @param  list<BetFigures>  $bets
     */
    public function risk(array $bets): RiskFigures
    {
        $settled = $this->settledInEventOrder($bets);
        $falls = $this->falls($settled);
        $last = $falls === [] ? null : $falls[count($falls) - 1];
        $streaks = $this->streaks($settled);
        $biggestWin = null;
        $biggestLoss = null;

        foreach ($settled as $bet) {
            $profit = $bet->profit ?? 0;

            if ($profit > 0 && ($biggestWin === null || $profit > $biggestWin->profit)) {
                $biggestWin = $bet;
            }

            if ($profit < 0 && ($biggestLoss === null || $profit < $biggestLoss->profit)) {
                $biggestLoss = $bet;
            }
        }

        $cashBets = array_filter($settled, fn (BetFigures $bet): bool => ! $bet->isFreeBet);
        $cashBetCount = count($cashBets);

        return new RiskFigures(
            maxDrawdown: $this->deepest($falls),
            currentDrawdown: $last !== null && $last->amount > 0 ? $last : null,
            longestWinningStreak: $this->longest($streaks, isWinning: true),
            longestLosingStreak: $this->longest($streaks, isWinning: false),
            currentStreak: $streaks === [] ? null : $streaks[count($streaks) - 1],
            biggestWin: $biggestWin,
            biggestLoss: $biggestLoss,
            averageStake: $cashBetCount === 0 ? null : intdiv(2 * $this->sumOfStakes($cashBets) + $cashBetCount, 2 * $cashBetCount),
        );
    }

    /**
     * The drawdown over time: how far cumulative profit is below its best so far, worked
     * out bet by bet as for the risk figures, with the deepest fall of each period from the
     * first settled bet's to the last's. The period follows from the range, as for profit
     * over time, but the points never start before the first bet: until then there is
     * nothing to fall from. Null without settled bets.
     *
     * @param  list<BetFigures>  $bets
     */
    public function drawdownOverTime(array $bets, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?DrawdownSeries
    {
        $falls = $this->falls($this->settledInEventOrder($bets));

        if ($falls === []) {
            return null;
        }

        $last = $falls[count($falls) - 1];
        $firstDay = CarbonImmutable::parse($falls[0]->lowAt->toDateString());
        $lastDay = CarbonImmutable::parse($last->lowAt->toDateString());
        $period = Period::forRange($firstDay->min($from ?? $firstDay), $lastDay->max($to ?? $lastDay));

        /** @var array<string, non-empty-list<int>> $amounts the amount after each bet, by the start of its period */
        $amounts = [];
        $startOf = [];

        foreach ($falls as $fall) {
            $day = $fall->lowAt->toDateString();
            $startOf[$day] ??= $period->start(CarbonImmutable::parse($day))->toDateString();
            $amounts[$startOf[$day]][] = $fall->amount;
        }

        $points = [];
        $current = 0;

        for ($start = $period->start($firstDay); $start->lessThanOrEqualTo($lastDay); $start = $period->next($start)) {
            $inPeriod = $amounts[$start->toDateString()] ?? [$current];
            $points[] = new DrawdownPoint($start, max($inPeriod));
            $current = $inPeriod[count($inPeriod) - 1];
        }

        return new DrawdownSeries($period, $points, $this->deepest($falls), $last);
    }

    /**
     * How many times the settled bets had 1, 2, 3 … losses in a row, by that length, up to
     * the longest losing streak of the risk figures; 0 for a length that never happened. A
     * run still going counts with its length so far. Empty without losses.
     *
     * @param  list<BetFigures>  $bets
     * @return array<int, int>
     */
    public function losingRuns(array $bets): array
    {
        $streaks = $this->streaks($this->settledInEventOrder($bets));
        $longest = $this->longest($streaks, isWinning: false);
        $runs = $longest === 0 ? [] : array_fill(1, $longest, 0);

        foreach ($streaks as $streak) {
            if (! $streak->isWinning) {
                $runs[$streak->length]++;
            }
        }

        return $runs;
    }

    /**
     * ROI and strike rate of the last `window` settled bets, defined as in totals(), after
     * each of the bets. A window counts bets, not days, in event order (ties by bet id), and
     * reaches back into the earlier bets: the settled bets that came before all of these.
     *
     * @param  list<BetFigures>  $bets
     * @param  positive-int  $window
     * @param  list<BetFigures>  $earlier
     */
    public function rolling(array $bets, int $window, array $earlier = []): RollingSeries
    {
        $before = $this->settledInEventOrder($earlier);
        $settled = [...$before, ...$this->settledInEventOrder($bets)];
        $start = null;
        $points = [];
        $profit = $turnover = $winners = $losers = 0;

        foreach ($settled as $index => $bet) {
            // The bet that enters the window counts, the one that leaves it no longer does.
            foreach ([[1, $bet], [-1, $settled[$index - $window] ?? null]] as [$sign, $moved]) {
                if ($moved !== null) {
                    $profit += $sign * ($moved->profit ?? 0);
                    $turnover += $sign * ($moved->isFreeBet ? 0 : $moved->stake);
                    $winners += $sign * (int) $moved->isWin();
                    $losers += $sign * (int) $moved->isLoss();
                }
            }

            if ($index < $window - 1) {
                continue;
            }

            $point = new RollingPoint(
                $bet->eventAt ?? throw new InvalidArgumentException('Form over the last bets needs the event date of every settled bet.'),
                $this->ratio($profit, $turnover),
                $this->ratio($winners, $winners + $losers),
            );

            if ($index < count($before)) {
                $start = $point;
            } else {
                $points[] = $point;
            }
        }

        return new RollingSeries($window, $points, $start, count($settled));
    }

    /**
     * How many settled bets made how much: bands of a round width from the biggest loss to
     * the biggest win, empty ones included, with the bets that made exactly 0 (void,
     * break-even, a lost free bet) in a band of their own. The width is the smallest that
     * needs at most MAX_PROFIT_BINS bands. Empty without settled bets.
     *
     * @param  list<BetFigures>  $bets
     * @return list<ProfitBin>
     */
    public function profitDistribution(array $bets): array
    {
        $profits = [];

        foreach ($bets as $bet) {
            if ($bet->profit !== null) {
                $profits[] = $bet->profit;
            }
        }

        if ($profits === []) {
            return [];
        }

        $band = fn (int $profit, int $width): int => intdiv(abs($profit) + $width - 1, $width) * ($profit <=> 0);
        $lowest = min(0, ...$profits);
        $highest = max(0, ...$profits);
        $width = RoundStep::smallest(fn (int $width): bool => $band($highest, $width) - $band($lowest, $width) < self::MAX_PROFIT_BINS);
        $byBand = [];

        foreach ($profits as $profit) {
            $byBand[$band($profit, $width)][] = $profit;
        }

        return array_map(fn (int $number): ProfitBin => new ProfitBin(
            number: $number,
            low: ($number > 0 ? $number - 1 : $number) * $width,
            high: ($number < 0 ? $number + 1 : $number) * $width,
            bets: count($byBand[$number] ?? []),
            profit: array_sum($byBand[$number] ?? []),
        ), range($band($lowest, $width), $band($highest, $width)));
    }

    /**
     * How far cumulative profit is below its best so far (at least 0, the start) after each
     * bet; the best is the last bet that reached it.
     *
     * @param  list<BetFigures>  $settled  in event order
     * @return list<Drawdown>
     */
    private function falls(array $settled): array
    {
        $cumulative = 0;
        $peak = 0;
        $peakAt = null;
        $falls = [];

        foreach ($settled as $bet) {
            $at = $bet->eventAt ?? throw new InvalidArgumentException('Drawdowns need the event date of every settled bet.');
            $cumulative += $bet->profit ?? 0;

            if ($cumulative >= $peak) {
                $peak = $cumulative;
                $peakAt = $at;
            }

            $falls[] = new Drawdown($peak - $cumulative, $peakAt, $at);
        }

        return $falls;
    }

    /**
     * The largest fall, the first on a tie; null when there was none.
     *
     * @param  list<Drawdown>  $falls
     */
    private function deepest(array $falls): ?Drawdown
    {
        $deepest = null;

        foreach ($falls as $fall) {
            if ($fall->amount > ($deepest->amount ?? 0)) {
                $deepest = $fall;
            }
        }

        return $deepest;
    }

    /**
     * Every run of wins or losses in a row, the last one still going. Pushes neither extend
     * nor break a run.
     *
     * @param  list<BetFigures>  $settled  in event order
     * @return list<Streak>
     */
    private function streaks(array $settled): array
    {
        $streaks = [];
        $current = null;

        foreach ($settled as $bet) {
            if (! $bet->isWin() && ! $bet->isLoss()) {
                continue;
            }

            if ($current !== null && $current->isWinning !== $bet->isWin()) {
                $streaks[] = $current;
                $current = null;
            }

            $current = new Streak($bet->isWin(), ($current->length ?? 0) + 1);
        }

        return $current === null ? $streaks : [...$streaks, $current];
    }

    /**
     * @param  list<Streak>  $streaks
     */
    private function longest(array $streaks, bool $isWinning): int
    {
        return max([0, ...array_map(fn (Streak $streak): int => $streak->isWinning === $isWinning ? $streak->length : 0, $streaks)]);
    }

    /**
     * The settled bets by event time, then by bet id; bets with neither keep their order.
     *
     * @param  list<BetFigures>  $bets
     * @return list<BetFigures>
     */
    private function settledInEventOrder(array $bets): array
    {
        $settled = array_values(array_filter($bets, fn (BetFigures $bet): bool => $bet->isSettled()));

        usort($settled, fn (BetFigures $a, BetFigures $b): int => [$a->eventAt?->getTimestamp(), $a->betId] <=> [$b->eventAt?->getTimestamp(), $b->betId]);

        return $settled;
    }

    /**
     * @param  iterable<BetFigures>  $bets
     */
    private function sumOfStakes(iterable $bets): int
    {
        $sum = 0;

        foreach ($bets as $bet) {
            $sum += $bet->stake;
        }

        return $sum;
    }

    private function ratio(int $numerator, int $denominator): ?string
    {
        return $denominator === 0 ? null : Decimal::divide((string) $numerator, (string) $denominator);
    }

    /**
     * @param  list<string>  $values  decimal strings
     */
    private function mean(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        $sum = '0';

        foreach ($values as $value) {
            $sum = Decimal::add($sum, $value);
        }

        return Decimal::divide($sum, (string) count($values));
    }

    /**
     * The middle value, or the mean of the middle two for an even number of values.
     *
     * @param  list<string>  $values  decimal strings
     */
    private function median(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        usort($values, fn (string $a, string $b): int => Decimal::compare($a, $b));
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1
            ? $values[$middle]
            : $this->mean([$values[$middle - 1], $values[$middle]]);
    }

    private function earliest(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a === null || ($b !== null && $b->lessThan($a)) ? $b : $a;
    }

    private function latest(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a === null || ($b !== null && $b->greaterThan($a)) ? $b : $a;
    }
}
