<?php

namespace Tests\Unit\Domain\Statistics;

use App\Domain\BetType;
use App\Domain\Statistics\BetFigures;
use App\Domain\Statistics\BreakdownRow;
use App\Domain\Statistics\BreakdownSort;
use App\Domain\Statistics\Dimension;
use App\Domain\Statistics\Drawdown;
use App\Domain\Statistics\DrawdownPoint;
use App\Domain\Statistics\DrawdownSeries;
use App\Domain\Statistics\Group;
use App\Domain\Statistics\MonthTotals;
use App\Domain\Statistics\OddsBand;
use App\Domain\Statistics\OddsBandRow;
use App\Domain\Statistics\Period;
use App\Domain\Statistics\ProfitBin;
use App\Domain\Statistics\ProfitPoint;
use App\Domain\Statistics\RiskFigures;
use App\Domain\Statistics\RollingPoint;
use App\Domain\Statistics\SportMonths;
use App\Domain\Statistics\StatisticsCalculator;
use App\Domain\Statistics\Streak;
use App\Domain\Statistics\Totals;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every expected number below was worked out by hand (and checked with `bc`) from the
 * fixture in bets(). Base currency EUR; Unibet is in EUR, Bet365 in GBP at 1.17 and
 * Danske Spil in DKK at 0.1341. In EUR minor units:
 *
 * | #  | Bookmaker   | Stake | Profit | Odds    | Settled    | Notes                         |
 * |----|-------------|-------|--------|---------|------------|-------------------------------|
 * | 1  | Unibet      | 2000  | +2200  | 2.1000  | 2026-10-01 | CLV +0.0769230769             |
 * | 2  | Bet365      | 1755  | −878   | 1.9500  | 2026-10-02 | −750 GBP × 1.17 = −877.5; CLV −0.0346534654 |
 * | 3  | Unibet      | 1000  | +1700  | 5.4000  | 2026-10-03 | acca, football + tennis; CLV +0.1020408163 |
 * | 4  | Bet365      | 1170  | +2340  | 3.0000  | 2026-10-05 | free bet                      |
 * | 5  | Danske Spil | 1341  | −1341  | 1.7500  | 2026-10-08 | CLV +0.0294117647             |
 * | 6  | Unibet      | 3000  | 0      | 2.0500  | 2026-10-08 | void: not in the strike rate; CLV 0 |
 * | 7  | Unibet      | 500   | 0      | 12.0000 | 2026-10-15 | free bet, lost: a loss in the strike rate |
 * | 8  | Danske Spil | 335   | +503   | 2.5000  | 2026-10-20 | 2500 DKK → 335.25; 3750 DKK → 502.875 |
 * | 9  | Unibet      | 5000  | +2500  | 1.5000  | 2026-10-21 |                               |
 * | 10 | Unibet      | 2000  | open   | 1.9000  |            |                               |
 * | 11 | Danske Spil | 1341  | open   | 3.6300  |            | acca, football + tennis       |
 * | 12 | Bet365      | 585   | open   | 1.8000  |            | free bet                      |
 */
class StatisticsCalculatorTest extends TestCase
{
    private const RATES = ['Unibet' => '1', 'Bet365' => '1.17', 'Danske Spil' => '0.1341'];

    private const IDS = [
        'Unibet' => 1, 'Bet365' => 2, 'Danske Spil' => 3,
        'Football' => 1, 'Tennis' => 2, 'Basketball' => 3,
        'Premier League' => 10, 'La Liga' => 11, 'Wimbledon' => 12, 'NBA' => 13, 'US Open' => 14, 'Champions League' => 15,
        'Arsenal' => 100, 'Chelsea' => 101, 'Real Madrid' => 102, 'FC Barcelona' => 103, 'Liverpool' => 104,
        'Carlos Alcaraz' => 105, 'Jannik Sinner' => 106, 'Boston Celtics' => 107, 'Los Angeles Lakers' => 108,
        '1X2' => 20, 'Asian handicap' => 21, 'Over/Under' => 22,
        'Own model' => 30,
        'value' => 40, 'live' => 41,
    ];

    private StatisticsCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new StatisticsCalculator;
    }

    public function test_totals_of_the_fixture(): void
    {
        $this->assertEquals(new Totals(
            settledBets: 9,
            openBets: 3,
            turnover: 14431,
            profit: 7024,
            roi: '0.4867299563',
            strikeRate: '0.6250000000',
            winningBets: 5,
            losingBets: 3,
            // #1–#5, #7–#9 (not the void #6): (1/2.1 + 1/1.95 + 1/5.4 + 1/3 + 1/1.75 + 1/12 + 1/2.5 + 1/1.5) ÷ 8, each 1/odds to 10 places
            breakEvenStrikeRate: '0.4036197598',
            averageOdds: '3.5833333333',
            // 1.50 1.75 1.95 2.05 [2.10] 2.50 3.00 5.40 12.00
            medianOdds: '2.1000',
            averageClv: '0.0347444385',
            clvBets: 5,
            beatCloseBets: 3,
            beatCloseRate: '0.6000000000',
            openStake: 3341,
        ), $this->calculator->totals($this->bets()));
    }

    public function test_totals_of_no_bets_have_no_ratios(): void
    {
        $this->assertEquals(new Totals(0, 0, 0, 0, null, null, 0, 0, null, null, null, null, 0, 0, null, 0), $this->calculator->totals([]));
    }

    public function test_one_long_shot_moves_the_average_odds_but_hardly_the_break_even_strike_rate_or_the_median(): void
    {
        $bets = array_map(fn (int $id): BetFigures => $this->settled(1000, $id % 2 === 0 ? 1000 : -1000, '2026-10-01', betId: $id), range(1, 20));
        $bets[] = $this->settled(1000, -1000, '2026-10-02', betId: 21, totalOdds: '50.0000');

        $totals = $this->calculator->totals($bets);

        // (20 × 2.00 + 50.00) ÷ 21
        $this->assertSame('4.2857142857', $totals->averageOdds);
        // (20 × 0.5 + 0.02) ÷ 21
        $this->assertSame('0.4771428571', $totals->breakEvenStrikeRate);
        $this->assertSame('2.0000', $totals->medianOdds);
    }

    public function test_the_break_even_strike_rate_leaves_out_pushes_and_open_bets(): void
    {
        $totals = $this->calculator->totals([
            $this->settled(1000, 1000, '2026-10-01', totalOdds: '2.0000'),
            $this->settled(1000, -1000, '2026-10-02', totalOdds: '4.0000'),
            $this->settled(1000, 0, '2026-10-03', totalOdds: '10.0000'),
            $this->bet('Unibet', 1000, null, null, '1.2500', null, [$this->leg('Football', 'Premier League')]),
        ]);

        // (1/2 + 1/4) ÷ 2; the push at 10.00 counts in the median of settled bets only
        $this->assertSame('0.3750000000', $totals->breakEvenStrikeRate);
        $this->assertSame('4.0000', $totals->medianOdds);
    }

    public function test_a_lost_free_bet_counts_in_the_break_even_strike_rate_like_in_the_strike_rate(): void
    {
        $totals = $this->calculator->totals([
            $this->settled(1000, 0, '2026-10-01', factor: '0', isFreeBet: true, totalOdds: '5.0000'),
            $this->settled(1000, 1000, '2026-10-02', totalOdds: '2.0000'),
        ]);

        $this->assertSame('0.5000000000', $totals->strikeRate);
        // (1/5 + 1/2) ÷ 2
        $this->assertSame('0.3500000000', $totals->breakEvenStrikeRate);
    }

    public function test_the_median_of_an_even_number_of_bets_is_the_mean_of_the_middle_two(): void
    {
        $totals = $this->calculator->totals([
            $this->settled(1000, 1000, '2026-10-01', totalOdds: '3.0000'),
            $this->settled(1000, 1000, '2026-10-02', totalOdds: '1.5000'),
            $this->settled(1000, -1000, '2026-10-03', totalOdds: '2.5000'),
            $this->settled(1000, -1000, '2026-10-04', totalOdds: '2.0000'),
        ]);

        $this->assertSame('2.2500000000', $totals->medianOdds);
    }

    public function test_only_pushes_have_no_break_even_strike_rate(): void
    {
        $totals = $this->calculator->totals([$this->settled(1000, 0, '2026-10-01')]);

        $this->assertNull($totals->strikeRate);
        $this->assertNull($totals->breakEvenStrikeRate);
        $this->assertSame('2.0000', $totals->medianOdds);
    }

    public function test_free_bets_add_profit_but_no_turnover(): void
    {
        $totals = $this->calculator->totals([
            $this->bet('Bet365', 1000, 2000, '3.00', '3.0000', '2026-10-05', [$this->leg('Basketball', 'NBA')], isFreeBet: true),
            $this->bet('Bet365', 500, null, null, '1.8000', null, [$this->leg('Basketball', 'NBA')], isFreeBet: true),
        ]);

        $this->assertSame(0, $totals->turnover);
        $this->assertSame(2340, $totals->profit);
        $this->assertNull($totals->roi);
        $this->assertSame(0, $totals->openStake);
        $this->assertSame(1, $totals->openBets);
    }

    public function test_breakdown_by_sport_counts_an_accumulator_under_each_of_its_sports(): void
    {
        $rows = $this->calculator->breakdown($this->bets(), Dimension::Sport);

        $this->assertSame(['Football', 'Tennis', 'Basketball'], $this->labels($rows));
        $this->assertSame([7, 2, 1], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $rows));

        [$football, $tennis, $basketball] = $rows;
        $this->assertSame(1, $football->group->key);
        $this->assertSame([13090, 6025, '0.4602750190', '0.6666666666', 2, 3341], $this->summary($football->totals));
        $this->assertSame([2341, 359, '0.1533532678', '0.5000000000', 1, 1341], $this->summary($tennis->totals));
        $this->assertSame('0.0657262905', $tennis->totals->averageClv);
        $this->assertSame([0, 2340, null, '1.0000000000', 1, 0], $this->summary($basketball->totals));
    }

    public function test_breakdown_by_bookmaker_orders_ties_by_name(): void
    {
        $rows = $this->calculator->breakdown($this->bets(), Dimension::Bookmaker);

        $this->assertSame(['Unibet', 'Bet365', 'Danske Spil'], $this->labels($rows));
        $this->assertSame([11000, 6400, '0.5818181818', '0.7500000000', 1, 2000], $this->summary($rows[0]->totals));
        $this->assertSame([1755, 1462, '0.8330484330', '0.5000000000', 1, 0], $this->summary($rows[1]->totals));
        $this->assertSame([1676, -838, '-0.5000000000', '0.5000000000', 1, 1341], $this->summary($rows[2]->totals));
    }

    public function test_bets_without_a_value_come_last(): void
    {
        $tipsters = $this->calculator->breakdown($this->bets(), Dimension::Tipster);

        $this->assertSame(['Own model', null], $this->labels($tipsters));
        $this->assertSame([3, 6], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $tipsters));
        $this->assertTrue($tipsters[1]->group->isNone());
    }

    public function test_breakdown_by_market_counts_an_accumulator_without_a_market_on_one_selection_under_none_too(): void
    {
        $rows = $this->calculator->breakdown($this->bets(), Dimension::Market);

        $this->assertSame(['1X2', 'Over/Under', 'Asian handicap', null], $this->labels($rows));
        $this->assertSame([7, 2, 1, 1], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $rows));
        $this->assertSame(1700, $rows[3]->totals->profit);
    }

    public function test_breakdown_by_tag_counts_a_bet_under_each_of_its_tags(): void
    {
        $rows = $this->calculator->breakdown($this->bets(), Dimension::Tag);

        $this->assertSame(['live', 'value', null], $this->labels($rows));
        $this->assertSame([2, 2, 6], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $rows));
        $this->assertSame([4040, 3900, 784], array_map(fn (BreakdownRow $row): int => $row->totals->profit, $rows));
    }

    public function test_breakdown_by_team_covers_every_event_the_team_took_part_in(): void
    {
        $arsenal = $this->calculator->breakdown($this->bets(), Dimension::Team)[0];

        $this->assertSame('Arsenal', $arsenal->group->label);
        $this->assertSame([8000, 6400, '0.8000000000', '0.7500000000', 1, 2000], $this->summary($arsenal->totals));
        $this->assertSame(4, $arsenal->totals->settledBets);
    }

    public function test_breakdown_by_bet_type(): void
    {
        $rows = $this->calculator->breakdown($this->bets(), Dimension::BetType);

        $this->assertEquals([new Group('single', 'Singles'), new Group('accumulator', 'Accumulators')], array_map(fn (BreakdownRow $row): Group => $row->group, $rows));
        $this->assertSame([8, 2], [$rows[0]->totals->settledBets, $rows[0]->totals->openBets]);
        $this->assertSame([1, 1], [$rows[1]->totals->settledBets, $rows[1]->totals->openBets]);
    }

    public function test_breakdown_by_month_of_the_event_date_is_newest_first(): void
    {
        $rows = $this->calculator->breakdown([
            $this->settled(1000, 500, '2026-09-30 23:59'),
            $this->settled(1000, -1000, '2026-10-01 00:00'),
            $this->settled(2000, 1000, '2026-11-15 12:00'),
            $this->settled(1000, 900, '2026-09-01 00:00'),
            $this->open(1000, '2026-12-05 18:00'),
        ], Dimension::Month);

        $this->assertEquals(
            [new Group('2026-12', 'Dec 2026'), new Group('2026-11', 'Nov 2026'), new Group('2026-10', 'Oct 2026'), new Group('2026-09', 'Sep 2026')],
            array_map(fn (BreakdownRow $row): Group => $row->group, $rows),
        );
        $this->assertSame([0, 1, 1, 2], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $rows));
        $this->assertSame([0, 1000, -1000, 1400], array_map(fn (BreakdownRow $row): int => $row->totals->profit, $rows));
        $this->assertSame(1, $rows[0]->totals->openBets);
    }

    public function test_breakdown_by_weekday_of_the_event_date_runs_monday_to_sunday(): void
    {
        $rows = $this->calculator->breakdown([
            $this->settled(1000, 1000, '2026-11-22 23:59'), // Sunday
            $this->settled(1000, -1000, '2026-11-23 00:00'), // Monday
            $this->settled(1000, 500, '2026-11-25 12:00'), // Wednesday
            $this->settled(1000, 2000, '2026-11-16 20:00'), // Monday
        ], Dimension::Weekday);

        $this->assertEquals(
            [new Group(1, 'Monday'), new Group(3, 'Wednesday'), new Group(7, 'Sunday')],
            array_map(fn (BreakdownRow $row): Group => $row->group, $rows),
        );
        $this->assertSame([2, 1, 1], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $rows));
        $this->assertSame([1000, 500, 1000], array_map(fn (BreakdownRow $row): int => $row->totals->profit, $rows));
    }

    public function test_a_breakdown_by_month_or_weekday_needs_the_event_date_of_every_bet(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator->breakdown($this->bets(), Dimension::Weekday);
    }

    /**
     * Bookmakers in the fixture: Unibet 5 settled, turnover 110.00, profit +64.00, ROI
     * 58.2 %, strike 75 %, CLV +6.0 %; Bet365 2, 17.55, +14.62, 83.3 %, 50 %, −3.5 %;
     * Danske Spil 2, 16.76, −8.38, −50 %, 50 %, +2.9 %.
     *
     * @return array<string, array{BreakdownSort, list<string>, list<string>}>
     */
    public static function sorts(): array
    {
        return [
            // Ties (2 bets, 50 % strike rate) go by label in both directions.
            'bets' => [BreakdownSort::Bets, ['Unibet', 'Bet365', 'Danske Spil'], ['Bet365', 'Danske Spil', 'Unibet']],
            'turnover' => [BreakdownSort::Turnover, ['Unibet', 'Bet365', 'Danske Spil'], ['Danske Spil', 'Bet365', 'Unibet']],
            'profit' => [BreakdownSort::Profit, ['Unibet', 'Bet365', 'Danske Spil'], ['Danske Spil', 'Bet365', 'Unibet']],
            'ROI' => [BreakdownSort::Roi, ['Bet365', 'Unibet', 'Danske Spil'], ['Danske Spil', 'Unibet', 'Bet365']],
            'strike rate' => [BreakdownSort::StrikeRate, ['Unibet', 'Bet365', 'Danske Spil'], ['Bet365', 'Danske Spil', 'Unibet']],
            'CLV' => [BreakdownSort::Clv, ['Unibet', 'Danske Spil', 'Bet365'], ['Bet365', 'Danske Spil', 'Unibet']],
        ];
    }

    /**
     * @param  list<string>  $descending
     * @param  list<string>  $ascending
     */
    #[DataProvider('sorts')]
    public function test_breakdown_sorted_by_a_column_with_ties_by_label(BreakdownSort $sort, array $descending, array $ascending): void
    {
        $this->assertSame($descending, $this->labels($this->calculator->breakdown($this->bets(), Dimension::Bookmaker, $sort)));
        $this->assertSame($ascending, $this->labels($this->calculator->breakdown($this->bets(), Dimension::Bookmaker, $sort, ascending: true)));
    }

    public function test_rows_without_a_value_for_the_sorted_column_come_last_either_way(): void
    {
        // Basketball has only a free bet: no turnover, so no ROI, and no closing odds.
        // ROI: football 46.0 %, tennis 15.3 %; CLV: football +3.6 %, tennis +6.6 %.
        $this->assertSame(['Football', 'Tennis', 'Basketball'], $this->labels($this->calculator->breakdown($this->bets(), Dimension::Sport, BreakdownSort::Roi)));
        $this->assertSame(['Tennis', 'Football', 'Basketball'], $this->labels($this->calculator->breakdown($this->bets(), Dimension::Sport, BreakdownSort::Roi, ascending: true)));
        $this->assertSame(['Tennis', 'Football', 'Basketball'], $this->labels($this->calculator->breakdown($this->bets(), Dimension::Sport, BreakdownSort::Clv)));
        $this->assertSame(['Football', 'Tennis', 'Basketball'], $this->labels($this->calculator->breakdown($this->bets(), Dimension::Sport, BreakdownSort::Clv, ascending: true)));
    }

    public function test_a_sorted_breakdown_ranks_the_none_row_with_the_others(): void
    {
        $tipsters = $this->calculator->breakdown($this->bets(), Dimension::Tipster, BreakdownSort::Bets);

        $this->assertSame([null, 'Own model'], $this->labels($tipsters));
        $this->assertSame([6, 3], array_map(fn (BreakdownRow $row): int => $row->totals->settledBets, $tipsters));
    }

    public function test_a_sorted_breakdown_by_month_or_weekday_breaks_ties_in_calendar_order(): void
    {
        $bets = [
            $this->settled(1000, 1000, '2026-09-07 12:00'), // Monday
            $this->settled(1000, 1000, '2026-11-04 12:00'), // Wednesday
            $this->settled(1000, -500, '2026-10-05 12:00'), // Monday
            $this->settled(1000, -500, '2026-10-07 12:00'), // Wednesday
        ];

        // September and November both made +10.00: newest first in either direction.
        $this->assertSame(['Nov 2026', 'Sep 2026', 'Oct 2026'], $this->labels($this->calculator->breakdown($bets, Dimension::Month, BreakdownSort::Profit)));
        $this->assertSame(['Oct 2026', 'Nov 2026', 'Sep 2026'], $this->labels($this->calculator->breakdown($bets, Dimension::Month, BreakdownSort::Profit, ascending: true)));
        // Monday and Wednesday are alike in every column.
        $this->assertSame(['Monday', 'Wednesday'], $this->labels($this->calculator->breakdown($bets, Dimension::Weekday, BreakdownSort::Profit)));
        $this->assertSame(['Monday', 'Wednesday'], $this->labels($this->calculator->breakdown($bets, Dimension::Weekday, BreakdownSort::Bets, ascending: true)));
    }

    public function test_odds_bands(): void
    {
        $rows = $this->calculator->oddsBands($this->bets());

        $this->assertSame(OddsBand::cases(), array_map(fn (OddsBandRow $row): OddsBand => $row->band, $rows));
        $this->assertSame([1, 2, 4, 0, 1, 1], array_map(fn (OddsBandRow $row): int => $row->totals->settledBets, $rows));
        $this->assertSame([0, 2, 0, 1, 0, 0], array_map(fn (OddsBandRow $row): int => $row->totals->openBets, $rows));
        $this->assertSame([5000, 3096, 5335, 0, 1000, 0], array_map(fn (OddsBandRow $row): int => $row->totals->turnover, $rows));
        $this->assertSame([2500, -2219, 5043, 0, 1700, 0], array_map(fn (OddsBandRow $row): int => $row->totals->profit, $rows));
        $this->assertSame(['0.5000000000', '-0.7167312661', '0.9452671040', null, '1.7000000000', null], array_map(fn (OddsBandRow $row): ?string => $row->totals->roi, $rows));
        $this->assertSame(['1.0000000000', '0.0000000000', '1.0000000000', null, '1.0000000000', '0.0000000000'], array_map(fn (OddsBandRow $row): ?string => $row->totals->strikeRate, $rows));
        // 1/1.5; (1/1.95 + 1/1.75) ÷ 2; (1/2.1 + 1/3 + 1/2.5) ÷ 3 without the void 2.05; none; 1/5.4; 1/12
        $this->assertSame(['0.6666666666', '0.5421245421', '0.4031746031', null, '0.1851851851', '0.0833333333'], array_map(fn (OddsBandRow $row): ?string => $row->totals->breakEvenStrikeRate, $rows));
    }

    public function test_profit_over_time_by_week(): void
    {
        $series = $this->calculator->profitOverTime($this->bets(), period: Period::Week);

        $this->assertSame(Period::Week, $series->period);
        $this->assertSame([
            ['2026-09-28', 3022, 3022],
            ['2026-10-05', 999, 4021],
            ['2026-10-12', 0, 4021],
            ['2026-10-19', 3003, 7024],
        ], $this->points($series->points));
    }

    public function test_profit_over_time_by_month_fills_the_whole_range(): void
    {
        $series = $this->calculator->profitOverTime($this->bets(), $this->date('2026-09-01'), $this->date('2026-10-31'), Period::Month);

        $this->assertSame([['2026-09-01', 0, 0], ['2026-10-01', 7024, 7024]], $this->points($series->points));
    }

    public function test_profit_over_time_without_a_range_runs_from_the_first_to_the_last_settled_bet(): void
    {
        $series = $this->calculator->profitOverTime($this->bets());
        $points = $this->points($series->points);

        $this->assertSame(Period::Day, $series->period);
        $this->assertCount(21, $points);
        $this->assertSame(['2026-10-01', 2200, 2200], $points[0]);
        $this->assertSame(['2026-10-04', 0, 3022], $points[3]);
        $this->assertSame(['2026-10-08', -1341, 4021], $points[7]);
        $this->assertSame(['2026-10-21', 2500, 7024], $points[20]);
    }

    public function test_profit_over_time_picks_the_period_from_the_range(): void
    {
        $series = $this->calculator->profitOverTime($this->bets(), $this->date('2026-07-24'), $this->date('2026-10-21'));

        $this->assertSame(Period::Week, $series->period);
        $this->assertSame(['2026-07-20', 0, 0], $this->points($series->points)[0]);
        $this->assertSame(['2026-10-19', 3003, 7024], $this->points($series->points)[13]);
        $this->assertCount(14, $series->points);
    }

    public function test_profit_over_time_without_settled_bets_has_no_points(): void
    {
        $open = array_values(array_filter($this->bets(), fn (BetFigures $bet): bool => ! $bet->isSettled()));

        $this->assertSame([], $this->calculator->profitOverTime($open, $this->date('2026-10-01'), $this->date('2026-10-21'))->points);
        $this->assertSame([], $this->calculator->profitOverTime([])->points);
    }

    public function test_profit_over_time_needs_the_event_date_of_every_settled_bet(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator->profitOverTime([$this->bet('Unibet', 1000, 1000, '2', '2.0000', null, [$this->leg('Football', 'Premier League')])]);
    }

    /**
     * In event order the cumulative profit runs 2200, 1322, 3022, 5362, 4021, 4021 (void),
     * 4021 (lost free bet), 4524, 7024: the largest fall is 5362 → 4021 and it has
     * recovered by the last bet. Win/loss run: W L W W L (push) L W W.
     */
    public function test_risk_figures_of_the_fixture(): void
    {
        $bets = $this->bets();
        $risk = $this->calculator->risk($bets);

        $this->assertEquals(new Drawdown(1341, $this->date('2026-10-05 23:30'), $this->date('2026-10-08 15:00')), $risk->maxDrawdown);
        $this->assertNull($risk->currentDrawdown);
        $this->assertSame([2, 2], [$risk->longestWinningStreak, $risk->longestLosingStreak]);
        $this->assertEquals(new Streak(true, 2), $risk->currentStreak);
        $this->assertSame($bets[8], $risk->biggestWin);
        $this->assertSame($bets[4], $risk->biggestLoss);
        // Settled cash stakes 14431 over 7 bets = 2061.57…
        $this->assertSame(2062, $risk->averageStake);
    }

    /**
     * Without the two free bets: 2200, 1322, 3022, 1681, 1681 (void), 2184, 4684. The
     * peak before the largest fall is now 3 October, and the losing run is only one.
     */
    public function test_risk_figures_count_free_bets_only_when_they_are_in_the_set(): void
    {
        $cash = array_values(array_filter($this->bets(), fn (BetFigures $bet): bool => ! $bet->isFreeBet));
        $risk = $this->calculator->risk($cash);

        $this->assertEquals(new Drawdown(1341, $this->date('2026-10-03 22:00'), $this->date('2026-10-08 15:00')), $risk->maxDrawdown);
        $this->assertSame([2, 1], [$risk->longestWinningStreak, $risk->longestLosingStreak]);
        $this->assertSame(2062, $risk->averageStake);
    }

    public function test_risk_figures_without_settled_bets(): void
    {
        $open = array_values(array_filter($this->bets(), fn (BetFigures $bet): bool => ! $bet->isSettled()));

        $this->assertEquals(new RiskFigures(null, null, 0, 0, null, null, null, null), $this->calculator->risk($open));
    }

    public function test_risk_figures_with_only_wins_have_no_drawdown_or_loss(): void
    {
        $risk = $this->calculator->risk([
            $this->settled(1000, 500, '2026-10-01'),
            $this->settled(1000, 1200, '2026-10-02'),
            $this->settled(1000, 300, '2026-10-03'),
        ]);

        $this->assertNull($risk->maxDrawdown);
        $this->assertNull($risk->currentDrawdown);
        $this->assertSame([3, 0], [$risk->longestWinningStreak, $risk->longestLosingStreak]);
        $this->assertEquals(new Streak(true, 3), $risk->currentStreak);
        $this->assertSame(1200, $risk->biggestWin?->profit);
        $this->assertNull($risk->biggestLoss);
    }

    /**
     * Cumulative 1000, 200, 700, 600: the largest fall (800) is over, but the profit is
     * still 400 below the peak of 1 October.
     */
    public function test_current_drawdown_is_the_fall_from_the_peak_to_the_last_bet(): void
    {
        $risk = $this->calculator->risk([
            $this->settled(1000, 1000, '2026-10-01'),
            $this->settled(800, -800, '2026-10-02'),
            $this->settled(500, 500, '2026-10-03'),
            $this->settled(100, -100, '2026-10-04'),
        ]);

        $this->assertEquals(new Drawdown(800, $this->date('2026-10-01'), $this->date('2026-10-02')), $risk->maxDrawdown);
        $this->assertEquals(new Drawdown(400, $this->date('2026-10-01'), $this->date('2026-10-04')), $risk->currentDrawdown);
        $this->assertEquals(new Streak(false, 1), $risk->currentStreak);
    }

    public function test_a_drawdown_from_the_first_bet_has_no_peak_date(): void
    {
        $risk = $this->calculator->risk([
            $this->settled(500, -500, '2026-10-01'),
            $this->settled(200, 200, '2026-10-02'),
        ]);

        $this->assertEquals(new Drawdown(500, null, $this->date('2026-10-01')), $risk->maxDrawdown);
        $this->assertEquals(new Drawdown(300, null, $this->date('2026-10-02')), $risk->currentDrawdown);
    }

    /**
     * In event order, ties by id: +100 (id 2), −300 (id 3), +50 (id 1): cumulative 100,
     * −200, −150. Taken in the order given, or by time alone, the peak would differ.
     */
    public function test_risk_figures_take_bets_in_event_order_with_ties_by_id(): void
    {
        $risk = $this->calculator->risk([
            $this->settled(50, 50, '2026-10-02 12:00', betId: 1),
            $this->settled(300, -300, '2026-10-01 18:00', betId: 3),
            $this->settled(100, 100, '2026-10-01 18:00', betId: 2),
        ]);

        $this->assertEquals(new Drawdown(300, $this->date('2026-10-01 18:00'), $this->date('2026-10-01 18:00')), $risk->maxDrawdown);
        $this->assertEquals(new Drawdown(250, $this->date('2026-10-01 18:00'), $this->date('2026-10-02 12:00')), $risk->currentDrawdown);
        $this->assertEquals(new Streak(true, 1), $risk->currentStreak);
    }

    public function test_pushes_neither_extend_nor_break_a_streak(): void
    {
        $risk = $this->calculator->risk([
            $this->settled(100, -100, '2026-10-01'),
            $this->settled(100, 0, '2026-10-02', factor: '1'),
            $this->settled(100, -100, '2026-10-03'),
        ]);

        $this->assertSame(2, $risk->longestLosingStreak);
        $this->assertEquals(new Streak(false, 2), $risk->currentStreak);
    }

    public function test_average_stake_leaves_out_free_bets_and_rounds_half_up_once(): void
    {
        $risk = $this->calculator->risk([
            $this->settled(1000, 1000, '2026-10-01'),
            $this->settled(1001, -1001, '2026-10-02'),
            $this->settled(5000, 5000, '2026-10-03', isFreeBet: true),
        ]);

        $this->assertSame(1001, $risk->averageStake);
    }

    public function test_risk_figures_need_the_event_date_of_every_settled_bet(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator->risk([$this->bet('Unibet', 1000, 1000, '2', '2.0000', null, [$this->leg('Football', 'Premier League')])]);
    }

    /**
     * By week the fixture's largest fall shows in the week of 5 October, although that week
     * made a profit. The week without bets stays there, and the last week ends at a new high
     * after a first bet that didn't make up for it.
     */
    public function test_drawdown_over_time_shows_the_lowest_point_of_each_period_and_the_risk_figures(): void
    {
        $series = $this->calculator->drawdownOverTime($this->bets(), $this->date('2026-07-24'), $this->date('2026-10-21'));

        $this->assertSame(Period::Week, $series?->period);
        $this->assertSame([['2026-09-28', 878], ['2026-10-05', 1341], ['2026-10-12', 1341], ['2026-10-19', 838]], $this->drawdowns($series));
        $this->assertDrawdownMatchesRisk($this->bets());
    }

    /**
     * One day: +100, −300, +250. Added up per day it would only be +50, no fall at all.
     */
    public function test_drawdown_over_time_is_worked_out_bet_by_bet_within_a_day(): void
    {
        $bets = [
            $this->settled(300, -300, '2026-10-01 18:00', betId: 3),
            $this->settled(250, 250, '2026-10-01 20:00', betId: 1),
            $this->settled(100, 100, '2026-10-01 18:00', betId: 2),
        ];
        $series = $this->calculator->drawdownOverTime($bets);

        $this->assertSame([['2026-10-01', 300]], $this->drawdowns($series));
        $this->assertEquals(new Drawdown(50, $this->date('2026-10-01 18:00'), $this->date('2026-10-01 20:00')), $series?->last);
        $this->assertDrawdownMatchesRisk($bets);
    }

    /**
     * Falls to −500, back to −200, nothing for two days (which stay at −200, not at the
     * low), then a new high.
     */
    public function test_a_period_without_bets_stays_at_the_drawdown_after_the_last_bet(): void
    {
        $bets = [
            $this->settled(500, -500, '2026-10-01 12:00'),
            $this->settled(300, 300, '2026-10-01 13:00'),
            $this->settled(200, 0, '2026-10-02 12:00', factor: '1'),
            $this->settled(300, 300, '2026-10-05 12:00'),
        ];
        $series = $this->calculator->drawdownOverTime($bets);

        $this->assertSame([['2026-10-01', 500], ['2026-10-02', 200], ['2026-10-03', 200], ['2026-10-04', 200], ['2026-10-05', 0]], $this->drawdowns($series));
        $this->assertSame(0, $series?->last->amount);
        $this->assertDrawdownMatchesRisk($bets);
    }

    public function test_a_range_with_a_mistyped_year_adds_no_drawdown_points(): void
    {
        $bets = [$this->settled(500, -500, '2026-09-20'), $this->settled(100, -100, '2026-10-02')];
        $series = $this->calculator->drawdownOverTime($bets, $this->date('0202-10-01'), $this->date('9999-12-31'));

        $this->assertSame(Period::Month, $series?->period);
        $this->assertSame([['2026-09-01', 500], ['2026-10-01', 600]], $this->drawdowns($series));
    }

    public function test_drawdown_over_time_without_a_fall_or_without_settled_bets(): void
    {
        $series = $this->calculator->drawdownOverTime([$this->settled(1000, 500, '2026-10-01'), $this->settled(1000, 100, '2026-10-02')]);

        $this->assertSame([['2026-10-01', 0], ['2026-10-02', 0]], $this->drawdowns($series));
        $this->assertNull($series?->deepest);
        $this->assertNull($this->calculator->drawdownOverTime([$this->open(1000, '2026-10-01')]));
    }

    public function test_drawdown_over_time_groups_by_the_same_period_as_profit_over_time(): void
    {
        $bets = $this->bets();

        foreach (['2026-10-01', '2026-09-22', '2026-09-21', '2026-04-24', '2026-04-22'] as $from) {
            $range = [$this->date($from), $this->date('2026-10-21')];

            $this->assertSame($this->calculator->profitOverTime($bets, ...$range)->period, $this->calculator->drawdownOverTime($bets, ...$range)?->period, "From {$from}");
        }
    }

    /**
     * L L W L (push) L L W W L: runs of 2, 3 and the one still going, 1.
     */
    public function test_losing_runs_count_each_length_up_to_the_longest(): void
    {
        $bets = [];

        foreach ([-100, -100, 100, -100, 0, -100, -100, 100, 100, -100] as $index => $profit) {
            $bets[] = $this->settled(100, $profit, '2026-10-01 12:00', betId: $index + 1);
        }

        $this->assertSame([1 => 1, 2 => 1, 3 => 1], $this->calculator->losingRuns(array_reverse($bets)));
        $this->assertSame(3, $this->calculator->risk($bets)->longestLosingStreak);
    }

    public function test_a_length_that_never_happened_counts_zero_times_and_a_lost_free_bet_is_a_loss(): void
    {
        $bets = [
            $this->settled(100, -100, '2026-10-01'),
            $this->settled(100, 0, '2026-10-02', factor: '0', isFreeBet: true),
            $this->settled(100, -100, '2026-10-03'),
            $this->settled(100, 100, '2026-10-04'),
            $this->settled(100, -100, '2026-10-05'),
            $this->open(100, '2026-10-06'),
        ];

        $this->assertSame([1 => 1, 2 => 0, 3 => 1], $this->calculator->losingRuns($bets));
    }

    public function test_there_are_no_losing_runs_without_losses(): void
    {
        $this->assertSame([], $this->calculator->losingRuns([$this->settled(100, 100, '2026-10-01'), $this->settled(100, 0, '2026-10-02')]));
        $this->assertSame([], $this->calculator->losingRuns([]));
    }

    /**
     * Free bets add profit but no turnover, a lost one is a loss and a push neither: every
     * window has the ROI and strike rate totals() gives for its bets.
     */
    public function test_rolling_form_is_the_roi_and_strike_rate_of_the_last_bets_after_each_bet(): void
    {
        $bets = [
            $this->settled(1000, 1500, '2026-10-01 12:00', betId: 1),
            $this->settled(3000, -3000, '2026-10-01 12:00', betId: 2),
            $this->settled(1000, 700, '2026-10-02', isFreeBet: true, betId: 3),
            $this->settled(1000, 0, '2026-10-03', factor: '0', isFreeBet: true, betId: 4),
            $this->settled(1000, 0, '2026-10-04', betId: 5),
            $this->settled(2000, 1000, '2026-10-05', betId: 6),
        ];
        $series = $this->calculator->rolling([...array_reverse($bets), $this->open(1000, '2026-10-02')], 3);

        $this->assertSame(['2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05'], array_map(fn (RollingPoint $point): string => $point->at->toDateString(), $series->points));
        $this->assertSame(['-0.2000000000', '-0.7666666666', '0.7000000000', '0.3333333333'], array_column($series->points, 'roi'));
        $this->assertSame(['0.6666666666', '0.3333333333', '0.5000000000', '0.5000000000'], array_column($series->points, 'strikeRate'));
        $this->assertNull($series->before);
        $this->assertSame(0, $series->missing());

        foreach ($series->points as $index => $point) {
            $totals = $this->calculator->totals(array_slice($bets, $index, 3));
            $this->assertSame([$totals->roi, $totals->strikeRate], [$point->roi, $point->strikeRate]);
        }
    }

    public function test_the_rolling_window_reaches_back_into_the_earlier_bets(): void
    {
        $earlier = [
            $this->settled(1000, 1000, '2026-09-03', betId: 3),
            $this->settled(1000, -1000, '2026-09-01', betId: 1),
            $this->settled(1000, 1000, '2026-09-02', betId: 2),
        ];
        $bets = [$this->settled(1000, -1000, '2026-10-01', betId: 4)];

        $series = $this->calculator->rolling($bets, 3, $earlier);
        $this->assertSame(['0.3333333333'], array_column($series->points, 'roi'));
        // Until the range's first bet the form is that of the bets before it.
        $this->assertEquals(new RollingPoint($this->date('2026-09-03'), '0.3333333333', '0.6666666666'), $series->before);

        $series = $this->calculator->rolling($bets, 4, $earlier);
        $this->assertSame(['0.0000000000'], array_column($series->points, 'roi'));
        $this->assertNull($series->before);
    }

    public function test_rolling_form_with_too_few_bets_has_no_points_and_says_how_many_are_missing(): void
    {
        $bets = [$this->settled(1000, 1000, '2026-10-02'), $this->settled(1000, 1000, '2026-10-03'), $this->open(1000, '2026-10-04')];

        $series = $this->calculator->rolling($bets, 5, [$this->settled(1000, 1000, '2026-10-01')]);
        $this->assertSame([[], 3, 2], [$series->points, $series->available, $series->missing()]);
        $this->assertSame(50, $this->calculator->rolling([], 50)->missing());
    }

    public function test_a_rolling_window_of_free_bets_has_no_roi_and_one_of_pushes_no_strike_rate(): void
    {
        $free = $this->calculator->rolling([$this->settled(1000, 1000, '2026-10-01', isFreeBet: true)], 1);
        $this->assertSame([[null], ['1.0000000000']], [array_column($free->points, 'roi'), array_column($free->points, 'strikeRate')]);

        $push = $this->calculator->rolling([$this->settled(1000, 0, '2026-10-01')], 1);
        $this->assertSame([['0.0000000000'], [null]], [array_column($push->points, 'roi'), array_column($push->points, 'strikeRate')]);
    }

    /**
     * From −10.00 to +65.00, bands of 5.00 would be 2 + 1 + 13, one too many, so they are
     * 10.00 wide. An amount on an edge is in the band nearer 0.
     */
    public function test_profit_distribution_counts_bets_in_round_bands_with_the_edge_in_the_band_nearer_zero(): void
    {
        $profits = [-1000, -1000, -1, 0, 0, 1, 1000, 1001, 2000, 6500];
        $bins = $this->calculator->profitDistribution([
            ...array_map(fn (int $profit): BetFigures => $this->settled(1000, $profit, '2026-10-01'), $profits),
            $this->settled(1000, 0, '2026-10-01', factor: '0', isFreeBet: true),
            $this->open(1000, '2026-10-01'),
        ]);

        $this->assertSame([
            [-1000, 0, 3, -2001],
            [0, 0, 3, 0],
            [0, 1000, 2, 1001],
            [1000, 2000, 2, 3001],
            [2000, 3000, 0, 0],
            [3000, 4000, 0, 0],
            [4000, 5000, 0, 0],
            [5000, 6000, 0, 0],
            [6000, 7000, 1, 6500],
        ], $this->bins($bins));
    }

    public function test_the_bands_of_the_profit_distribution_are_as_narrow_as_the_limit_allows(): void
    {
        $widths = [];

        // 14 bands of wins and the one at 0 are the most; one cent more needs wider ones.
        foreach ([1, 1400, 1401, 14000, 14001, 35001, 1_000_000_000] as $profit) {
            $bins = $this->calculator->profitDistribution([$this->settled(1000, $profit, '2026-10-01')]);
            $widths[$profit] = $bins[1]->high;

            $this->assertLessThanOrEqual(StatisticsCalculator::MAX_PROFIT_BINS, count($bins));
            $this->assertSame(1, $bins[count($bins) - 1]->bets);
        }

        $this->assertSame([1 => 100, 1400 => 100, 1401 => 200, 14000 => 1000, 14001 => 2000, 35001 => 5000, 1_000_000_000 => 100_000_000], $widths);
    }

    public function test_the_profit_distribution_always_has_the_band_at_zero_unless_nothing_is_settled(): void
    {
        $this->assertSame([[-100, 0, 1, -50], [0, 0, 0, 0]], $this->bins($this->calculator->profitDistribution([$this->settled(1000, -50, '2026-10-01')])));
        $this->assertSame([-1, 0], array_column($this->calculator->profitDistribution([$this->settled(1000, -50, '2026-10-01')]), 'number'));
        $this->assertSame([[0, 0, 1, 0]], $this->bins($this->calculator->profitDistribution([$this->settled(1000, 0, '2026-10-01')])));
        $this->assertSame([], $this->calculator->profitDistribution([$this->open(1000, '2026-10-01')]));
    }

    public function test_monthly_totals_run_from_the_first_to_the_last_month_with_settled_bets(): void
    {
        $months = $this->calculator->monthly([
            $this->settled(1000, 1500, '2026-01-31 23:59'),
            $this->open(1000, '2026-05-02'),
            $this->settled(1000, -1000, '2025-11-30'),
            $this->settled(3000, 500, '2026-01-01 00:00'),
            $this->open(1000, '2026-01-05'),
        ]);

        $this->assertSame(['2025-11-01', '2025-12-01', '2026-01-01'], array_map(fn (MonthTotals $month): string => $month->start->toDateString(), $months));
        $this->assertSame([[1, 0, -1000], [0, 0, 0], [2, 0, 2000]], array_map(fn (MonthTotals $month): array => [$month->totals->settledBets, $month->totals->openBets, $month->totals->profit], $months));
        $this->assertSame(['-1.0000000000', null, '0.5000000000'], array_map(fn (MonthTotals $month): ?string => $month->totals->roi, $months));
        $this->assertSame([], $this->calculator->monthly([$this->open(1000, '2026-05-02')]));
    }

    public function test_sports_by_month_counts_an_accumulator_under_each_of_its_sports(): void
    {
        $football = $this->leg('Football', 'Premier League');
        $tennis = $this->leg('Tennis', 'Wimbledon');

        $sports = $this->calculator->sportsByMonth([
            // Football twice in one accumulator counts once.
            $this->bet('Unibet', 1000, 3000, '4', '4.0000', '2026-01-10', [$football, $football, $tennis]),
            $this->bet('Unibet', 2000, -2000, '0', '2.0000', '2026-01-20', [$football]),
            $this->bet('Unibet', 500, 500, '2', '2.0000', '2026-03-05', [$football]),
            $this->bet('Unibet', 500, null, null, '2.0000', '2026-02-05', [$tennis]),
        ]);

        // Most settled bets first.
        $this->assertSame(['Football', 'Tennis'], array_map(fn (SportMonths $row): ?string => $row->sport->label, $sports));
        // February has no settled bet, so neither sport has it.
        $this->assertSame(['2026-01', '2026-03'], array_keys($sports[0]->months));
        $this->assertSame(['2026-01'], array_keys($sports[1]->months));
        $this->assertSame([2, 1000], [$sports[0]->months['2026-01']->settledBets, $sports[0]->months['2026-01']->profit]);
        $this->assertSame([1, 3000], [$sports[1]->months['2026-01']->settledBets, $sports[1]->months['2026-01']->profit]);
        $this->assertSame([], $this->calculator->sportsByMonth([$this->bet('Unibet', 500, null, null, '2.0000', '2026-02-05', [$tennis])]));
    }

    /**
     * @return list<array{string, int}>
     */
    private function drawdowns(?DrawdownSeries $series): array
    {
        return array_map(fn (DrawdownPoint $point): array => [$point->start->toDateString(), $point->amount], $series->points ?? []);
    }

    /**
     * The series' deepest and last points are the max and current drawdown.
     *
     * @param  list<BetFigures>  $bets
     */
    private function assertDrawdownMatchesRisk(array $bets): void
    {
        $series = $this->calculator->drawdownOverTime($bets);
        $risk = $this->calculator->risk($bets);

        $this->assertNotNull($series);
        $this->assertEquals($risk->maxDrawdown, $series->deepest);
        $this->assertSame($risk->maxDrawdown->amount ?? 0, max(array_column($this->drawdowns($series), 1)));
        $this->assertSame($risk->currentDrawdown->amount ?? 0, $series->last->amount);
    }

    /**
     * @param  list<ProfitBin>  $bins
     * @return list<array{int, int, int, int}>
     */
    private function bins(array $bins): array
    {
        return array_map(fn (ProfitBin $bin): array => [$bin->low, $bin->high, $bin->bets, $bin->profit], $bins);
    }

    /**
     * A settled single at Unibet (EUR) on football; the factor follows from the profit
     * unless given.
     */
    private function settled(int $stake, int $profit, string $eventAt, ?string $factor = null, bool $isFreeBet = false, ?int $betId = null, string $totalOdds = '2.0000'): BetFigures
    {
        return new BetFigures(
            stake: $stake,
            profit: $profit,
            factor: $factor ?? ($profit > 0 ? '2' : ($profit < 0 ? '0' : '1')),
            exchangeRate: '1',
            type: BetType::Single,
            isFreeBet: $isFreeBet,
            totalOdds: $totalOdds,
            eventAt: CarbonImmutable::parse($eventAt),
            betId: $betId,
        );
    }

    /**
     * An open single at Unibet (EUR) on football, its event on the given date.
     */
    private function open(int $stake, string $eventAt): BetFigures
    {
        return new BetFigures(
            stake: $stake,
            profit: null,
            factor: null,
            exchangeRate: '1',
            type: BetType::Single,
            isFreeBet: false,
            totalOdds: '2.0000',
            eventAt: CarbonImmutable::parse($eventAt),
        );
    }

    /**
     * @return list<BetFigures>
     */
    private function bets(): array
    {
        return [
            $this->bet('Unibet', 2000, 2200, '2.10', '2.1000', '2026-10-01 10:00', [$this->leg('Football', 'Premier League', '1X2', ['Arsenal', 'Chelsea'])], tipster: 'Own model', tags: ['value'], closingOdds: ['1.950']),
            $this->bet('Bet365', 1500, -750, '0.5', '1.9500', '2026-10-02 21:00', [$this->leg('Football', 'La Liga', 'Asian handicap', ['Real Madrid', 'FC Barcelona'])], closingOdds: ['2.020']),
            $this->bet('Unibet', 1000, 1700, '2.70', '5.4000', '2026-10-03 22:00', [
                $this->leg('Football', 'Premier League', '1X2', ['Liverpool', 'Arsenal']),
                $this->leg('Tennis', 'Wimbledon', null, ['Carlos Alcaraz', 'Jannik Sinner']),
                $this->leg('Football', 'La Liga', 'Over/Under', ['Real Madrid', 'FC Barcelona']),
            ], tipster: 'Own model', tags: ['value', 'live'], closingOdds: ['1.400', '2.000', '1.750']),
            $this->bet('Bet365', 1000, 2000, '3.00', '3.0000', '2026-10-05 23:30', [$this->leg('Basketball', 'NBA', '1X2', ['Boston Celtics', 'Los Angeles Lakers'])], isFreeBet: true, tags: ['live']),
            $this->bet('Danske Spil', 10000, -10000, '0', '1.7500', '2026-10-08 15:00', [$this->leg('Tennis', 'US Open', '1X2', ['Jannik Sinner', 'Carlos Alcaraz'])], tipster: 'Own model', closingOdds: ['1.700']),
            $this->bet('Unibet', 3000, 0, '1', '2.0500', '2026-10-08 20:00', [$this->leg('Football', 'Premier League', 'Over/Under', ['Chelsea', 'Liverpool'])], closingOdds: ['2.050']),
            $this->bet('Unibet', 500, 0, '0', '12.0000', '2026-10-15 20:00', [$this->leg('Football', 'Premier League', '1X2', ['Arsenal', 'Chelsea'])], isFreeBet: true),
            $this->bet('Danske Spil', 2500, 3750, '2.50', '2.5000', '2026-10-20 22:00', [$this->leg('Football', 'Champions League', '1X2', ['Liverpool', 'Real Madrid'])]),
            $this->bet('Unibet', 5000, 2500, '1.50', '1.5000', '2026-10-21 18:00', [$this->leg('Football', 'Premier League', '1X2', ['Arsenal', 'Liverpool'])]),
            $this->bet('Unibet', 2000, null, null, '1.9000', null, [$this->leg('Football', 'Premier League', 'Over/Under', ['Arsenal', 'Liverpool'])]),
            $this->bet('Danske Spil', 10000, null, null, '3.6300', null, [
                $this->leg('Football', 'Premier League', '1X2', ['Liverpool', 'Chelsea']),
                $this->leg('Tennis', 'US Open', '1X2', ['Jannik Sinner', 'Carlos Alcaraz']),
            ]),
            $this->bet('Bet365', 500, null, null, '1.8000', null, [$this->leg('Basketball', 'NBA', '1X2', ['Boston Celtics', 'Los Angeles Lakers'])], isFreeBet: true),
        ];
    }

    /**
     * @param  int  $stake  minor units of the bookmaker's currency
     * @param  int|null  $profit  minor units of the bookmaker's currency
     * @param  string|null  $factor  the bet factor, null while open
     * @param  list<array{sport: string, competition: string, market: string|null, teams: list<string>}>  $legs
     * @param  list<string>  $tags
     * @param  list<string|null>  $closingOdds
     */
    private function bet(string $bookmaker, int $stake, ?int $profit, ?string $factor, string $totalOdds, ?string $eventAt, array $legs, bool $isFreeBet = false, ?string $tipster = null, array $tags = [], array $closingOdds = []): BetFigures
    {
        $group = fn (string $name): Group => new Group(self::IDS[$name], $name);

        return new BetFigures(
            stake: $stake,
            profit: $profit,
            factor: $factor,
            exchangeRate: self::RATES[$bookmaker],
            type: BetType::forSelectionCount(count($legs)),
            isFreeBet: $isFreeBet,
            totalOdds: $totalOdds,
            closingOdds: $closingOdds,
            groups: [
                Dimension::Bookmaker->value => [$group($bookmaker)],
                Dimension::Tipster->value => $tipster === null ? [] : [$group($tipster)],
                Dimension::Tag->value => array_map($group, $tags),
                Dimension::Sport->value => array_map(fn (array $leg): Group => $group($leg['sport']), $legs),
                Dimension::Competition->value => array_map(fn (array $leg): Group => $group($leg['competition']), $legs),
                Dimension::Market->value => array_map(fn (array $leg): Group => $leg['market'] === null ? Group::none() : $group($leg['market']), $legs),
                Dimension::Team->value => array_merge(...array_map(fn (array $leg): array => array_map($group, $leg['teams']), $legs)),
            ],
            eventAt: $eventAt === null ? null : CarbonImmutable::parse($eventAt),
        );
    }

    /**
     * @param  list<string>  $teams
     * @return array{sport: string, competition: string, market: string|null, teams: list<string>}
     */
    private function leg(string $sport, string $competition, ?string $market = '1X2', array $teams = []): array
    {
        return ['sport' => $sport, 'competition' => $competition, 'market' => $market, 'teams' => $teams];
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    /**
     * @param  list<BreakdownRow>  $rows
     * @return list<string|null>
     */
    private function labels(array $rows): array
    {
        return array_map(fn (BreakdownRow $row): ?string => $row->group->label, $rows);
    }

    /**
     * Turnover, profit, ROI, strike rate, open bets and open stake.
     *
     * @return array{int, int, string|null, string|null, int, int}
     */
    private function summary(Totals $totals): array
    {
        return [$totals->turnover, $totals->profit, $totals->roi, $totals->strikeRate, $totals->openBets, $totals->openStake];
    }

    /**
     * @param  list<ProfitPoint>  $points
     * @return list<array{string, int, int}>
     */
    private function points(array $points): array
    {
        return array_map(fn (ProfitPoint $point): array => [$point->start->toDateString(), $point->profit, $point->cumulativeProfit], $points);
    }
}
