<?php

namespace App\Domain\Import\Sportmarket;

use App\Domain\BetType;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Find the orders of an import that look like a bet the user already entered by hand, e.g.
 * while the order was still open, per "Import from Sportmarket" in docs/spec.md: a single
 * without `external_ref` at the chosen bookmaker, with exactly the same stake, the same
 * event name (ignoring case) and placed at most 24 hours before or after the order. Open
 * and settled bets count, deleted ones don't. Nothing is changed.
 */
final class PossibleDuplicates
{
    private const SECONDS_APART = 24 * 60 * 60;

    /**
     * @param  list<ImportedOrder>  $orders  read for the bookmaker's currency
     * @return array<string, Bet> the bet (with its selections) each possible duplicate looks
     *                            like, by order id; the one placed closest to the order when
     *                            there are several
     */
    public function find(User $user, Bookmaker $bookmaker, array $orders): array
    {
        $imports = [];

        foreach ($orders as $order) {
            if ($order->bet !== null) {
                $imports[$order->orderId] = $order->bet;
            }
        }

        if ($imports === []) {
            return [];
        }

        $placed = array_values(array_map(fn (ImportedBet $bet): CarbonImmutable => $bet->placedAt, $imports));

        // Loaded once for the whole file; the event name is compared in PHP, since SQLite
        // and Postgres fold the case of letters like Ø and é differently.
        $candidates = $user->bets()
            ->where('bookmaker_id', $bookmaker->id)
            ->where('currency', $bookmaker->currency->value)
            ->where('type', BetType::Single->value)
            ->whereNull('external_ref')
            ->whereIn('stake', array_values(array_unique(array_map(fn (ImportedBet $bet): int => $bet->stake, $imports))))
            ->whereBetween('placed_at', [
                min($placed)->subSeconds(self::SECONDS_APART),
                max($placed)->addSeconds(self::SECONDS_APART),
            ])
            ->with('selections')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Bet $bet): string => $this->key($bet->stake, $bet->selections->sole()->event_name));

        $duplicates = [];

        foreach ($imports as $orderId => $import) {
            $apart = fn (Bet $bet): int => (int) abs($bet->placed_at->getTimestamp() - $import->placedAt->getTimestamp());

            $match = $candidates
                ->get($this->key($import->stake, $import->eventName))
                ?->filter(fn (Bet $bet): bool => $apart($bet) <= self::SECONDS_APART)
                ->sortBy($apart)
                ->first();

            if ($match !== null) {
                $duplicates[(string) $orderId] = $match;
            }
        }

        return $duplicates;
    }

    /**
     * What a bet and an order must have in common, besides the time.
     */
    private function key(int $stake, string $eventName): string
    {
        return $stake.' '.mb_strtolower($eventName);
    }
}
