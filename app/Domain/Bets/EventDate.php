<?php

namespace App\Domain\Bets;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * When a bet is decided, which is the date statistics count it on (`bets.event_at`): the
 * latest start among its selections (an accumulator is decided by its last leg), else the
 * time it was placed. A bet cashed out in full before that is decided by the cash out. It
 * is never before the bet was placed.
 *
 * A Sportmarket import has no start times, only a game date, so an imported bet uses the
 * instant it was imported with (`bets.imported_event_at`) instead of the placed date,
 * unless the user gives a selection a start time.
 */
final class EventDate
{
    /**
     * @param  list<DateTimeInterface|null>  $startTimes  the selections' start times, null when one has none
     * @param  DateTimeInterface|null  $importedAt  for an imported bet: the instant it was imported with (its game date)
     * @param  DateTimeInterface|null  $cashedOutAt  for a bet cashed out in full: when it was cashed out (its settlement date)
     */
    public static function forBet(DateTimeInterface $placedAt, array $startTimes, ?DateTimeInterface $importedAt = null, ?DateTimeInterface $cashedOutAt = null): CarbonImmutable
    {
        $placed = CarbonImmutable::instance($placedAt);
        $latestStart = null;

        foreach ($startTimes as $startTime) {
            if ($startTime !== null && ($latestStart === null || $startTime > $latestStart)) {
                $latestStart = CarbonImmutable::instance($startTime);
            }
        }

        $event = $latestStart ?? ($importedAt === null ? $placed : CarbonImmutable::instance($importedAt));

        if ($cashedOutAt !== null) {
            $event = $event->min($cashedOutAt);
        }

        return $event->max($placed);
    }
}
