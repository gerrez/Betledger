<?php

namespace Tests\Unit\Livewire;

use App\Livewire\Charts\LosingRunsChart;
use PHPUnit\Framework\TestCase;

class LosingRunsChartTest extends TestCase
{
    public function test_each_length_has_a_bar_and_the_longest_is_marked(): void
    {
        $chart = LosingRunsChart::fromCounts([1 => 8, 2 => 4, 3 => 0, 4 => 1]);

        $this->assertNotNull($chart);
        $this->assertSame('4 losses in a row, once', $chart->longest);
        $this->assertSame(['8', '6', '4', '2', '0'], array_column($chart->ticks, 'value'));
        $this->assertSame([false, false, false, true], array_column($chart->runs, 'isLongest'));
        $this->assertSame(['top' => '0.0%', 'height' => '100.0%', 'tone' => 'count', 'isDown' => false, 'isClipped' => false], $chart->runs[0]['bar']);
        $this->assertNull($chart->runs[2]['bar']);
        $this->assertSame('marked', $chart->runs[3]['bar']['tone'] ?? null);
        $this->assertSame([
            ['1 loss', '8 times'],
            ['2 losses in a row', '4 times'],
            ['3 losses in a row', 'never'],
            ['4 losses in a row', 'once'],
        ], $chart->tableRows());
    }

    public function test_there_is_no_chart_without_losses(): void
    {
        $this->assertNull(LosingRunsChart::fromCounts([]));
    }
}
