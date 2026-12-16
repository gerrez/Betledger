<?php

namespace App\Livewire\Overview;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\LocalTime;
use App\Domain\Odds;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\BetCard;
use App\Models\Bet;
use App\Models\Selection;

/**
 * An open bet as the overview's preview shows it: display strings and the stake. Expects
 * the bet's bookmaker and selections to be loaded.
 */
final readonly class OpenBetRow
{
    private function __construct(
        public int $id,
        public string $title,
        public string $meta,
        public Amount $stake,
        public string $totalOdds,
    ) {}

    /**
     * A single shows its pick, bookmaker and start ("Arsenal −0.25 · Pinnacle · today
     * 18:30"); an accumulator how far it has got and its bookmaker ("2 of 3 won ·
     * Bet365"). A free bet says so last. A stake in another currency than the base currency
     * also shows in the base currency.
     */
    public static function fromBet(Bet $bet, LocalTime $localTime, Currency $baseCurrency): self
    {
        $now = $localTime->now();
        $selections = $bet->selections;
        $first = $selections->firstOrFail();
        $isAccumulator = $selections->count() > 1;

        $meta = $isAccumulator
            ? [self::progress(array_values($selections->all())), $bet->bookmaker->name]
            : [$first->pick, $bet->bookmaker->name, $first->event_starts_at === null ? null : BetCard::formatTime($localTime->toLocal($first->event_starts_at), $now)];

        return new self(
            id: $bet->id,
            title: $isAccumulator ? $selections->count().'-fold accumulator' : $first->event_name,
            meta: implode(' · ', array_filter([...$meta, $bet->is_free_bet ? 'free bet' : null])),
            stake: Amount::of($bet->stake, $bet->currency)->inBase($bet->exchange_rate, $baseCurrency),
            totalOdds: Odds::format($bet->total_odds),
        );
    }

    /**
     * How many of an accumulator's selections have a result: "2 of 3 won" while every
     * one of them won, else "2 of 3 settled"; null while none has.
     *
     * @param  list<Selection>  $selections
     */
    private static function progress(array $selections): ?string
    {
        $results = array_values(array_filter(array_map(fn (Selection $selection): ?SelectionResult => $selection->result, $selections)));

        if ($results === []) {
            return null;
        }

        $allWon = array_filter($results, fn (SelectionResult $result): bool => $result !== SelectionResult::Won) === [];

        return count($results).' of '.count($selections).($allWon ? ' won' : ' settled');
    }
}
