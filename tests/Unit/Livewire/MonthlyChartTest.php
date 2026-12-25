<?php

namespace Tests\Unit\Livewire;

use App\Domain\BetType;
use App\Domain\Currency;
use App\Domain\Statistics\BetFigures;
use App\Domain\Statistics\StatisticsCalculator;
use App\Livewire\Charts\MonthlyChart;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class MonthlyChartTest extends TestCase
{
    public function test_profit_and_roi_have_a_bar_each_on_an_axis_of_their_own(): void
    {
        $chart = $this->chart([
            ...$this->bets('2026-08', 10, stake: 10000, profit: 2000),
            ...$this->bets('2026-09', 10, stake: 10000, profit: -1000),
        ]);

        $this->assertSame('per month from August 2026 to September 2026', $chart->description);
        $this->assertSame(['200', '100', '0', '−100'], array_column($chart->profitTicks, 'value'));
        $this->assertSame(['20%', '10%', '0%', '−10%'], array_column($chart->roiTicks, 'value'));
        $this->assertSame(['top' => '0.0%', 'height' => '66.7%', 'tone' => 'profit', 'isDown' => false, 'isClipped' => false], $chart->months[0]['profitBar']);
        $this->assertSame(['top' => '66.7%', 'height' => '33.3%', 'tone' => 'loss', 'isDown' => true, 'isClipped' => false], $chart->months[1]['roiBar']);
        $this->assertSame(['+€200.00', '−€100.00'], array_map(fn (array $month): string => $month['profit']->text, $chart->months));
        $this->assertSame(['+20.0%', '−10.0%'], array_column($chart->months, 'roi'));
        $this->assertSame(['bets of 2026-08', 'bets of 2026-09'], array_column($chart->months, 'href'));
        $this->assertSame([false, false], [$chart->hasFadedMonths, $chart->hasClippedRoi]);
    }

    public function test_an_empty_month_has_no_bars_and_no_link(): void
    {
        $chart = $this->chart([...$this->bets('2026-08', 1), ...$this->bets('2026-10', 1)]);

        $empty = $chart->months[1];
        $this->assertSame('September 2026', $empty['name']);
        $this->assertSame([0, false, null, null, null], [$empty['bets'], $empty['isFaded'], $empty['href'], $empty['profitBar'], $empty['roiBar']]);
        $this->assertSame(['September 2026', '—', '—', '0'], $chart->tableRows()[1]);
    }

    public function test_months_with_fewer_than_ten_bets_are_faded(): void
    {
        $chart = $this->chart([...$this->bets('2026-08', 9), ...$this->bets('2026-09', 10)]);

        $this->assertSame([true, false], array_column($chart->months, 'isFaded'));
        $this->assertTrue($chart->hasFadedMonths);
    }

    public function test_the_roi_axis_stops_at_fifty_percent_and_a_clipped_bar_has_its_value(): void
    {
        $chart = $this->chart([
            ...$this->bets('2026-08', 1, stake: 1000, profit: 2005),
            ...$this->bets('2026-09', 1, stake: 1000, profit: -1000),
            ...$this->bets('2026-10', 1, stake: 1000, profit: 500),
        ]);

        $this->assertSame(['50%', '25%', '0%', '−25%', '−50%'], array_column($chart->roiTicks, 'value'));
        $this->assertSame(['+201%', '−100%', null], array_column($chart->months, 'clippedRoi'));
        $this->assertSame(['0.0%', '50.0%', '0.0%'], array_column(array_column($chart->months, 'roiBar'), 'top'));
        $this->assertSame([true, true, false], array_column(array_column($chart->months, 'roiBar'), 'isClipped'));
        $this->assertTrue($chart->hasClippedRoi);
    }

    public function test_a_month_with_only_free_bets_has_a_profit_but_no_roi(): void
    {
        $month = $this->chart($this->bets('2026-08', 1, profit: 3000, isFreeBet: true))->months[0];

        $this->assertSame('profit', $month['profitBar']['tone'] ?? null);
        $this->assertSame([null, '—'], [$month['roiBar'], $month['roi']]);
    }

    public function test_a_month_that_broke_even_still_has_a_bar(): void
    {
        $chart = $this->chart($this->bets('2026-08', 1, profit: 0));

        $this->assertSame('in August 2026', $chart->description);
        $this->assertSame(['top' => '100.0%', 'height' => '0.0%', 'tone' => 'even', 'isDown' => false, 'isClipped' => false], $chart->months[0]['profitBar']);
    }

    public function test_the_year_is_named_on_the_first_and_last_month_and_each_january(): void
    {
        $chart = $this->chart([...$this->bets('2025-11', 1), ...$this->bets('2026-03', 1)]);

        $this->assertSame(['Nov' => '2025', 'Dec' => null, 'Jan' => '2026', 'Feb' => null, 'Mar' => '2026'], array_column($chart->months, 'year', 'label'));
    }

    public function test_there_is_no_chart_without_months(): void
    {
        $this->assertNull(MonthlyChart::fromMonths([], Currency::Eur, fn (string $month): string => $month));
    }

    /**
     * @param  list<BetFigures>  $bets
     */
    private function chart(array $bets): MonthlyChart
    {
        $chart = MonthlyChart::fromMonths((new StatisticsCalculator)->monthly($bets), Currency::Eur, fn (string $month): string => "bets of {$month}");
        $this->assertNotNull($chart);

        return $chart;
    }

    /**
     * Equal settled bets in the month.
     *
     * @return list<BetFigures>
     */
    private function bets(string $month, int $count, int $stake = 1000, int $profit = 100, bool $isFreeBet = false): array
    {
        return array_fill(0, $count, new BetFigures(
            stake: $stake,
            profit: $profit,
            factor: $profit > 0 ? '2' : ($profit < 0 ? '0' : '1'),
            exchangeRate: '1',
            type: BetType::Single,
            isFreeBet: $isFreeBet,
            totalOdds: '2.0000',
            eventAt: CarbonImmutable::parse("{$month}-15 12:00"),
        ));
    }
}
