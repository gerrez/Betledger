<?php

namespace App\Domain\Bets;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Whether an instant can be a bet's settlement date (6.18): not before the bet was
 * placed and not in the future.
 */
final class SettlementDate
{
    /**
     * What is wrong with the instant as the settlement date, or null. Times are typed to
     * the minute, so any time in the minute the bet was placed is allowed.
     *
     * @param  DateTimeInterface|null  $now  null to leave out the future check, for a saved date that isn't being changed
     */
    public static function problem(DateTimeInterface $settledAt, DateTimeInterface $placedAt, ?DateTimeInterface $now): ?string
    {
        if ($settledAt < CarbonImmutable::instance($placedAt)->startOfMinute()) {
            return 'The bet can’t be settled before it was placed.';
        }

        if ($now !== null && $settledAt > $now) {
            return 'The settled time can’t be in the future.';
        }

        return null;
    }
}
