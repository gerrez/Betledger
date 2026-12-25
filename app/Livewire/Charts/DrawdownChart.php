<?php

namespace App\Livewire\Charts;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\Statistics\DrawdownPoint;
use App\Domain\Statistics\DrawdownSeries;
use Illuminate\Support\Str;

/**
 * The drawdown over time as the Charts page draws it: a line that is 0 at a new high and
 * negative below it, through the lowest point of each period, ending on the value after the
 * last bet. The deepest and the last value also show as text, as on Statistics' Risk tiles.
 */
final readonly class DrawdownChart
{
    /**
     * @param  LineChart|null  $line  null when profit never fell below its best
     * @param  string|null  $deepestOn  the event date of the bet at the deepest point
     */
    private function __construct(
        public ?LineChart $line,
        public Amount $deepest,
        public ?string $deepestOn,
        public Amount $last,
    ) {}

    /**
     * The chart for a series, or null without one (nothing settled).
     */
    public static function fromSeries(?DrawdownSeries $series, Currency $currency): ?self
    {
        if ($series === null) {
            return null;
        }

        $deepest = Amount::of(-($series->deepest->amount ?? 0), $currency, signed: true);
        $last = Amount::of(-$series->last->amount, $currency, signed: true);
        $period = $series->period->value;

        return new self(
            line: $series->deepest === null ? null : LineChart::through(
                [
                    ...array_map(fn (DrawdownPoint $point): array => LineChart::periodPoint($series->period, $point->start, -$point->amount), $series->points),
                    ['label' => 'After the last bet, '.$series->last->lowAt->format('j M Y'), 'date' => 'Last bet', 'value' => -$series->last->amount],
                ],
                $currency,
                signed: true,
                caption: "Lowest point of each {$period}",
                description: "Profit below its best so far, by {$period} of the event: at most {$deepest->text}, after the last bet {$last->text}",
                headings: [Str::ucfirst($period), 'Below the best so far'],
            ),
            deepest: $deepest,
            deepestOn: $series->deepest?->lowAt->format('j M Y'),
            last: $last,
        );
    }
}
