<?php

namespace App\Livewire\Bets;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\LocalTime;
use App\Domain\Money;
use App\Domain\Odds;
use App\Domain\Settlement\SelectionResult;
use App\Models\Bet;
use App\Models\Selection;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a bet's card in the bets list shows, as display strings. Expects the bet's
 * bookmaker and its selections' competitions to be loaded.
 */
final readonly class BetCard
{
    /**
     * @param  list<array{pick: string, event: string, odds: string, status: string, tone: 'won'|'lost'|'void'|'pending'}>  $legs
     * @param  array{label: string, chip: string, payout: string, profit: Amount}|null  $result  null while the bet is open; label is the large block's heading, chip the small result chip's
     * @param  array{selection: int, prompt: string}|null  $settle  the pending selection an open bet offers result buttons for
     * @param  string|null  $lastResult  the undoable result of a selection that left the bet open
     * @param  bool  $canUndo  whether the card offers to undo the latest result set from the bets list
     * @param  bool  $leadsWithProfit  whether the card shows the signed profit as its main number with a result chip: a settled bet, unless it was just settled and can be undone, when the large result block shows instead
     */
    private function __construct(
        public int $id,
        public string $title,
        public string $meta,
        public Amount $stake,
        public string $totalOdds,
        public bool $isFreeBet,
        public bool $isAccumulator,
        public array $legs,
        public ?array $result,
        public ?array $settle,
        public ?string $lastResult,
        public bool $canUndo,
        public bool $leadsWithProfit,
    ) {}

    /**
     * Times are shown in the user's zone, and "today" is the user's today. The stake and
     * profit of a bet in another currency than the base currency also show in the base
     * currency.
     *
     * @param  Selection|null  $undoable  the bet's selection whose result the card offers to undo
     */
    public static function fromBet(Bet $bet, LocalTime $localTime, Currency $baseCurrency, ?Selection $undoable = null): self
    {
        $now = $localTime->now();
        $selections = $bet->selections;
        $first = $selections->firstOrFail();
        $isAccumulator = $selections->count() > 1;

        $meta = $isAccumulator
            ? [$bet->bookmaker->name, 'placed '.self::formatTime($localTime->toLocal($bet->placed_at), $now)]
            : [
                $first->competition?->name,
                $bet->bookmaker->name,
                $first->event_starts_at === null
                    ? 'placed '.self::formatTime($localTime->toLocal($bet->placed_at), $now)
                    : self::formatTime($localTime->toLocal($first->event_starts_at), $now),
            ];
        $result = self::result($bet, $baseCurrency, $undoable);

        return new self(
            id: $bet->id,
            title: self::title($bet),
            meta: implode(' · ', array_filter($meta)),
            stake: Amount::withBase($bet->stake, $bet->currency, $bet->exchange_rate, $baseCurrency),
            totalOdds: Odds::format($bet->total_odds),
            isFreeBet: $bet->is_free_bet,
            isAccumulator: $isAccumulator,
            legs: array_values($selections->map(fn (Selection $selection): array => self::leg($selection, $localTime, $now))->all()),
            result: $result,
            settle: self::settle($bet),
            lastResult: $undoable !== null && ! $bet->isSettled() ? $undoable->pick.': '.$undoable->result?->label() : null,
            canUndo: $undoable !== null,
            leadsWithProfit: $result !== null && $undoable === null,
        );
    }

    /**
     * What a bet is called: a single's event, else "3-fold accumulator".
     */
    public static function title(Bet $bet): string
    {
        $count = $bet->selections->count();

        return $count > 1 ? $count.'-fold accumulator' : $bet->selections->firstOrFail()->event_name;
    }

    /**
     * A date and time relative to now: "today 18:30", "tomorrow 18:30", "yesterday 18:30",
     * the weekday within six days ("Sat 11:05"), else the date ("14 Oct 18:30", or
     * "14 Oct 2025" in another year). Both must be in the same (the user's) zone, so the
     * days compared are local days (LocalTime::toLocal()).
     */
    public static function formatTime(CarbonInterface $time, CarbonInterface $now): string
    {
        $days = (int) $now->copy()->startOfDay()->diffInDays($time->copy()->startOfDay());

        return match (true) {
            $days === 0 => $time->format('\t\o\d\a\y H:i'),
            $days === 1 => $time->format('\t\o\m\o\r\r\o\w H:i'),
            $days === -1 => $time->format('\y\e\s\t\e\r\d\a\y H:i'),
            abs($days) < 7 => $time->format('D H:i'),
            $time->year === $now->year => $time->format('j M H:i'),
            default => $time->format('j M Y'),
        };
    }

    /**
     * @return array{pick: string, event: string, odds: string, status: string, tone: 'won'|'lost'|'void'|'pending'}
     */
    private static function leg(Selection $selection, LocalTime $localTime, CarbonInterface $now): array
    {
        $event = $selection->event_name;

        if ($selection->result === null && $selection->event_starts_at !== null) {
            $event .= ' · '.self::formatTime($localTime->toLocal($selection->event_starts_at), $now);
        }

        return [
            'pick' => $selection->pick,
            'event' => $event,
            'odds' => Odds::format($selection->odds),
            'status' => $selection->result?->label() ?? 'Pending',
            'tone' => match ($selection->result) {
                SelectionResult::Won, SelectionResult::HalfWon => 'won',
                SelectionResult::Lost, SelectionResult::HalfLost => 'lost',
                SelectionResult::Void => 'void',
                null => 'pending',
            },
        ];
    }

    /**
     * @return array{label: string, chip: string, payout: string, profit: Amount}|null
     */
    private static function result(Bet $bet, Currency $baseCurrency, ?Selection $undoable): ?array
    {
        if (! $bet->isSettled() || $bet->payout === null || $bet->profit === null) {
            return null;
        }

        $chip = self::resultChip($bet);

        return [
            'label' => $bet->isCashedOut() ? $chip : self::settledLabel($bet->selections, $undoable?->result),
            'chip' => $chip,
            'payout' => Money::format($bet->payout, $bet->currency),
            'profit' => Amount::withBase($bet->profit, $bet->currency, $bet->exchange_rate, $baseCurrency, signed: true),
        ];
    }

    /**
     * "Settled: Won" for a single; for an accumulator "Settled", or which result just
     * settled it when that can be undone.
     *
     * @param  Collection<int, Selection>  $selections
     */
    private static function settledLabel(Collection $selections, ?SelectionResult $undoable): string
    {
        if ($selections->count() === 1) {
            $result = $selections->firstOrFail()->result;

            return $result === null ? 'Settled' : 'Settled: '.$result->label();
        }

        if ($undoable === null) {
            return 'Settled';
        }

        $leg = $selections->contains(fn (Selection $selection): bool => $selection->result === null) ? 'Leg' : 'Final leg';

        return $leg.' '.mb_strtolower($undoable->label()).' · bet settled';
    }

    /**
     * The result chip of a settled bet, on its card and its detail page: "Cashed out",
     * else a single's result ("½ Won"). An accumulator is "Won" when it made a profit,
     * "Void" when every selection was void, "Break even" when it paid back exactly its
     * stake, else "Lost" (a loss, or a free bet that came back with nothing).
     */
    public static function resultChip(Bet $bet): string
    {
        if ($bet->isCashedOut()) {
            return 'Cashed out';
        }

        $selections = $bet->selections;

        if ($selections->count() === 1) {
            return $selections->firstOrFail()->result?->label() ?? 'Settled';
        }

        return match (true) {
            $bet->profit > 0 => SelectionResult::Won->label(),
            $selections->every(fn (Selection $selection): bool => $selection->result === SelectionResult::Void) => SelectionResult::Void->label(),
            // A lost free bet has no profit either, but came back with nothing.
            $bet->profit === 0 && $bet->payout > 0 => 'Break even',
            default => SelectionResult::Lost->label(),
        };
    }

    /**
     * The selection an open bet offers result buttons for: the pending one that starts
     * soonest (those without a start time last, then in entry order).
     *
     * @return array{selection: int, prompt: string}|null
     */
    private static function settle(Bet $bet): ?array
    {
        if ($bet->isSettled()) {
            return null;
        }

        $pending = $bet->selections
            ->filter(fn (Selection $selection): bool => $selection->result === null)
            ->sortBy([
                fn (Selection $a, Selection $b): int => ($a->event_starts_at === null) <=> ($b->event_starts_at === null),
                fn (Selection $a, Selection $b): int => $a->event_starts_at <=> $b->event_starts_at,
                fn (Selection $a, Selection $b): int => $a->position <=> $b->position,
            ]);
        $next = $pending->first();

        if ($next === null) {
            return null;
        }

        return [
            'selection' => $next->id,
            'prompt' => match (true) {
                $bet->selections->count() === 1 => 'How did it go?',
                $pending->count() === 1 => "Settle the last selection, {$next->pick}:",
                default => "Settle the next selection, {$next->pick}:",
            },
        ];
    }
}
