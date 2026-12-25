<?php

namespace Tests\Unit\Livewire;

use App\Domain\Currency;
use App\Domain\Statistics\Drawdown;
use App\Domain\Statistics\DrawdownPoint;
use App\Domain\Statistics\DrawdownSeries;
use App\Domain\Statistics\Period;
use App\Livewire\Charts\DrawdownChart;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class DrawdownChartTest extends TestCase
{
    public function test_the_line_goes_down_from_zero_and_ends_on_the_value_after_the_last_bet(): void
    {
        $peakAt = CarbonImmutable::parse('2026-08-02');
        $chart = DrawdownChart::fromSeries(new DrawdownSeries(
            Period::Month,
            [
                new DrawdownPoint(CarbonImmutable::parse('2026-08-01'), 0),
                new DrawdownPoint(CarbonImmutable::parse('2026-09-01'), 40000),
                new DrawdownPoint(CarbonImmutable::parse('2026-10-01'), 20000),
            ],
            new Drawdown(40000, $peakAt, CarbonImmutable::parse('2026-09-14')),
            new Drawdown(10000, $peakAt, CarbonImmutable::parse('2026-10-20')),
        ), Currency::Eur);

        $this->assertNotNull($chart?->line);
        $this->assertSame(['−€400.00', '14 Sep 2026', '−€100.00'], [$chart->deepest->text, $chart->deepestOn, $chart->last->text]);
        $this->assertSame(['0', '−100', '−200', '−300', '−400'], array_column($chart->line->ticks, 'value'));
        $this->assertSame('M0 0 L250 0 L500 260 L750 130 L1000 65', $chart->line->line);
        $this->assertSame('Lowest point of each month', $chart->line->caption);
        $this->assertSame('Profit below its best so far, by month of the event: at most −€400.00, after the last bet −€100.00', $chart->line->description);
        $this->assertSame(['Month', 'Below the best so far'], $chart->line->headings);
        $this->assertSame(['Aug 2026', 'Sep 2026', 'Oct 2026', 'Last bet'], array_column($chart->line->dates, 'label'));
        $this->assertSame([
            ['August 2026', '€0.00'],
            ['September 2026', '−€400.00'],
            ['October 2026', '−€200.00'],
            ['After the last bet, 20 Oct 2026', '−€100.00'],
        ], $chart->line->tableRows());
    }

    public function test_there_is_no_line_when_profit_never_fell_and_no_chart_without_settled_bets(): void
    {
        $at = CarbonImmutable::parse('2026-10-20');
        $chart = DrawdownChart::fromSeries(new DrawdownSeries(Period::Day, [new DrawdownPoint($at, 0)], null, new Drawdown(0, $at, $at)), Currency::Eur);

        $this->assertNotNull($chart);
        $this->assertNull($chart->line);
        $this->assertNull(DrawdownChart::fromSeries(null, Currency::Eur));
    }
}
