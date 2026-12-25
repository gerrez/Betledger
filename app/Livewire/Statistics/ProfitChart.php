<?php

namespace App\Livewire\Statistics;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Statistics\ProfitPoint;
use App\Domain\Statistics\ProfitSeries;
use App\Livewire\Bets\Feedback;
use App\Livewire\Charts\LineChart;
use Illuminate\Support\Str;

/**
 * The profit-over-time series as Statistics and Home draw it: a line through the cumulative
 * profit at the end of each period.
 */
final class ProfitChart
{
    /**
     * The chart for a series, or null when it has no points (nothing settled).
     */
    public static function fromSeries(ProfitSeries $series, Currency $currency): ?LineChart
    {
        $points = $series->points;

        if ($points === []) {
            return null;
        }

        $periods = count($points);

        return LineChart::through(
            array_map(fn (ProfitPoint $point): array => [
                ...LineChart::periodPoint($series->period, $point->start, $point->cumulativeProfit, $currency),
                // Two short lines: one would be too wide for the label on a phone.
                'notes' => [
                    Money::format($point->profit, $currency, signed: true)." this {$series->period->value}",
                    Feedback::betCount($point->bets),
                ],
            ], $points),
            caption: "Cumulative, by {$series->period->value} of the event",
            description: "Cumulative profit over {$periods} ".Str::plural($series->period->value, $periods)
                .', ending at '.Money::format($points[$periods - 1]->cumulativeProfit, $currency, signed: true),
            headings: [Str::ucfirst($series->period->value), 'Cumulative profit', "In the {$series->period->value}"],
        );
    }
}
