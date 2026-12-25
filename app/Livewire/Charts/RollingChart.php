<?php

namespace App\Livewire\Charts;

use App\Domain\Percent;
use App\Domain\Statistics\RollingPoint;
use App\Domain\Statistics\RollingSeries;
use App\Livewire\Statistics\TotalsDisplay;

/**
 * The rolling ROI or strike rate as the Charts page draws it: a line with a point per
 * settled bet, the figure of the last `window` bets up to it. When the range starts with a
 * full window behind it, the line starts from that window's figure. A bet after which there
 * is no figure (no turnover, or nothing won or lost in the window) has no point.
 */
final readonly class RollingChart
{
    /** How many bets the window can hold. */
    public const WINDOWS = [50, 100, 250];

    public const DEFAULT_WINDOW = 100;

    /**
     * @param  string  $name  "ROI" or "Strike rate"
     * @param  LineChart|null  $line  null when there is nothing to draw, for the reason in `$emptyText`
     * @param  string  $last  the figure after the last bet
     * @param  'profit'|'loss'|'even'  $lastTone
     */
    private function __construct(
        public int $window,
        public bool $showsStrikeRate,
        public string $name,
        public ?LineChart $line,
        public string $last,
        public string $lastTone,
        public ?string $emptyText,
    ) {}

    public static function fromSeries(RollingSeries $series, bool $showsStrikeRate): self
    {
        $name = $showsStrikeRate ? 'Strike rate' : 'ROI';
        $figure = fn (?RollingPoint $point): ?string => $showsStrikeRate ? $point?->strikeRate : $point?->roi;
        $text = fn (?string $figure): string => $figure === null ? TotalsDisplay::NONE : Percent::format($figure, signed: ! $showsStrikeRate);
        $points = [];

        foreach ($series->points as $point) {
            $value = $figure($point);

            if ($value !== null) {
                $points[] = [
                    'label' => $point->at->format('j M Y, H:i'),
                    'date' => $point->at->format('j M Y'),
                    'value' => ValueAxis::percentage($value),
                    'text' => $text($value),
                ];
            }
        }

        $start = $figure($series->before);
        $last = $text($figure($series->points[count($series->points) - 1] ?? null));

        return new self(
            window: $series->window,
            showsStrikeRate: $showsStrikeRate,
            name: $name,
            line: $points === [] ? null : LineChart::through(
                $points,
                caption: "After each bet, over the last {$series->window} settled bets",
                description: "{$name} of the last {$series->window} settled bets, after each bet from {$points[0]['date']} to {$points[count($points) - 1]['date']}, ending at {$last}",
                headings: ['After the bet of', $name],
                start: $start === null ? null : ValueAxis::percentage($start),
                isPercentage: true,
            ),
            last: $last,
            lastTone: $showsStrikeRate ? 'even' : TotalsDisplay::tone($last),
            emptyText: match (true) {
                $points !== [] => null,
                $series->missing() > 0 => 'This needs '.$series->window.' settled bets and there '.($series->available === 1 ? 'is' : 'are')." {$series->available} so far: {$series->missing()} more ".($series->missing() === 1 ? 'is' : 'are').' needed.',
                $showsStrikeRate => "None of the last {$series->window} bets won or lost, so there is no strike rate.",
                default => "The last {$series->window} bets were all free bets, which have no turnover, so there is no ROI.",
            },
        );
    }

    /**
     * The window for a URL parameter; an unknown one means the default.
     */
    public static function window(string $parameter): int
    {
        return in_array($parameter, array_map(strval(...), self::WINDOWS), true) ? (int) $parameter : self::DEFAULT_WINDOW;
    }
}
