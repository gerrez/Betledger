<?php

namespace App\Livewire\Bets;

use App\Domain\Amount;
use App\Domain\BetValue;
use App\Domain\ClosingLineValue;
use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\LocalTime;
use App\Domain\Money;
use App\Domain\Odds;
use App\Domain\Settlement\CashedOut;
use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Models\Bet;
use App\Models\PartialCashOut;
use App\Models\Selection;
use App\Models\Tag;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * What the bet detail page shows, as display strings. Expects the bet's bookmaker,
 * tipster, tags, partial cash outs and its selections' sports, competitions and
 * markets to be loaded.
 */
final readonly class BetDetail
{
    /**
     * @param  bool  $isCashedOut  settled by a cash out: it pays the cash-out amount, whatever the results
     * @param  array{chip: string, profit: Amount, payout: Amount, isManual: bool, calculatedPayout: Amount}|null  $result  null while the bet is open
     * @param  array{payout: Amount, profit: Amount}|null  $potential  what an open bet pays if every pending selection wins
     * @param  list<array{id: int, pick: string, meta: string, startsAt: string|null, startsIn: string|null, odds: string, hasResult: bool, buttons: list<array{result: string, label: string, isPressed: bool, tone: 'won'|'lost'|'void'}>, closingOdds: string|null, clv: array{label: string, tone: 'profit'|'loss'|'even'}|null}>  $selections
     * @param  array{percent: string, tone: 'profit'|'loss'|'even'}|null  $clv  the bet's CLV, when every selection has closing odds
     * @param  list<array{label: string, value: string, isEditable?: bool}>  $facts  an editable one links to the edit form
     * @param  string|null  $confirmResultChange  the warning to confirm before a result changes, while the payout was entered by hand
     * @param  list<array{at: string, amount: Amount, stake: Amount}>  $partialCashOuts  oldest first: when, the amount taken and the part of the stake it cashed out
     * @param  string|null  $stakeOn  the stake still on, once part of the bet was cashed out
     * @param  string|null  $cashOutAmount  what the bookmaker paid for the cash out, while cashed out
     */
    private function __construct(
        public string $title,
        public bool $isAccumulator,
        public bool $isFreeBet,
        public bool $isCashedOut,
        public ?array $result,
        public ?array $potential,
        public array $selections,
        public ?array $clv,
        public array $facts,
        public ?string $notes,
        public string $currency,
        public ?string $confirmResultChange,
        public array $partialCashOuts,
        public ?string $stakeOn,
        public ?string $cashOutAmount,
    ) {}

    public static function fromBet(Bet $bet, Currency $baseCurrency, SettlementCalculator $calculator, LocalTime $localTime): self
    {
        $selections = $bet->selections;
        $isAccumulator = $selections->count() > 1;
        $legs = array_values($selections->map(fn (Selection $selection): Leg => new Leg($selection->odds, $selection->result))->all());
        $clv = ClosingLineValue::forBet($bet->total_odds, array_values($selections->map(fn (Selection $selection): ?string => $selection->closing_odds)->all()));
        $cashedOut = $bet->cashedOut();
        $stakeOn = $cashedOut->isNothing() ? null : Money::format($cashedOut->stakeOn($bet->stake), $bet->currency);

        return new self(
            title: BetCard::title($bet),
            isAccumulator: $isAccumulator,
            isFreeBet: $bet->is_free_bet,
            isCashedOut: $bet->isCashedOut(),
            result: self::result($bet, $baseCurrency, $calculator, $legs, $cashedOut),
            potential: self::potential($bet, $calculator, $legs, $cashedOut),
            selections: array_values($selections->map(fn (Selection $selection): array => self::selection($selection, $localTime))->all()),
            clv: $isAccumulator && $clv !== null ? ['percent' => ClosingLineValue::formatPercent($clv), 'tone' => self::clvTone($clv)] : null,
            facts: self::facts($bet, $baseCurrency, $localTime, $stakeOn),
            notes: $bet->notes,
            currency: $bet->currency->value,
            confirmResultChange: $bet->payout_is_manual && $bet->payout !== null
                ? 'You entered this payout ('.Money::format($bet->payout, $bet->currency).') yourself. Changing a result replaces it with the calculated payout.'
                : null,
            partialCashOuts: array_values($bet->partialCashOuts->map(fn (PartialCashOut $part): array => [
                'at' => self::formatDateTime($part->cashed_out_at, $localTime),
                'amount' => Amount::of($part->amount, $bet->currency),
                'stake' => Amount::of($part->stake, $bet->currency),
            ])->all()),
            stakeOn: $stakeOn,
            cashOutAmount: $bet->cash_out_amount === null ? null : Money::format($bet->cash_out_amount, $bet->currency),
        );
    }

    /**
     * An instant in full, in the user's zone: "7 Oct 2026, 17:42".
     */
    public static function formatDateTime(CarbonInterface $time, LocalTime $localTime): string
    {
        return $localTime->toLocal($time)->format('j M Y, H:i');
    }

    /**
     * A selection's result buttons, one per result, with the one it has pressed.
     *
     * @return list<array{result: string, label: string, isPressed: bool, tone: 'won'|'lost'|'void'}>
     */
    public static function resultButtons(?SelectionResult $current): array
    {
        return array_map(fn (SelectionResult $result): array => [
            'result' => $result->value,
            'label' => $result->label(),
            'isPressed' => $current === $result,
            'tone' => match ($result) {
                SelectionResult::Won, SelectionResult::HalfWon => 'won',
                SelectionResult::Lost, SelectionResult::HalfLost => 'lost',
                SelectionResult::Void => 'void',
            },
        ], SelectionResult::cases());
    }

    /**
     * @param  list<Leg>  $legs
     * @return array{chip: string, profit: Amount, payout: Amount, isManual: bool, calculatedPayout: Amount}|null
     */
    private static function result(Bet $bet, Currency $baseCurrency, SettlementCalculator $calculator, array $legs, CashedOut $cashedOut): ?array
    {
        if (! $bet->isSettled() || $bet->payout === null || $bet->profit === null) {
            return null;
        }

        $calculated = $calculator->settle($bet->stake, $bet->is_free_bet, $legs, cashedOut: $cashedOut)->payout ?? $bet->payout;

        return [
            'chip' => BetCard::resultChip($bet),
            'profit' => Amount::withBase($bet->profit, $bet->currency, $bet->exchange_rate, $baseCurrency, signed: true),
            'payout' => Amount::of($bet->payout, $bet->currency),
            'isManual' => $bet->payout_is_manual,
            'calculatedPayout' => Amount::of($calculated, $bet->currency),
        ];
    }

    /**
     * @param  list<Leg>  $legs
     * @return array{payout: Amount, profit: Amount}|null
     */
    private static function potential(Bet $bet, SettlementCalculator $calculator, array $legs, CashedOut $cashedOut): ?array
    {
        if ($bet->isSettled()) {
            return null;
        }

        $settlement = $calculator->ifPendingWin($bet->stake, $bet->is_free_bet, $legs, $cashedOut);

        return [
            'payout' => Amount::of($settlement->payout, $bet->currency),
            'profit' => Amount::of($settlement->profit, $bet->currency, signed: true),
        ];
    }

    /**
     * @return array{id: int, pick: string, meta: string, startsAt: string|null, startsIn: string|null, odds: string, hasResult: bool, buttons: list<array{result: string, label: string, isPressed: bool, tone: 'won'|'lost'|'void'}>, closingOdds: string|null, clv: array{label: string, tone: 'profit'|'loss'|'even'}|null}
     */
    private static function selection(Selection $selection, LocalTime $localTime): array
    {
        $clv = $selection->closing_odds === null ? null : ClosingLineValue::forBet($selection->odds, [$selection->closing_odds]);

        return [
            'id' => $selection->id,
            'pick' => $selection->pick,
            'meta' => implode(' · ', array_filter([$selection->event_name, $selection->competition?->name, $selection->market?->name])),
            'startsAt' => $selection->event_starts_at === null ? null : self::formatDateTime($selection->event_starts_at, $localTime),
            'startsIn' => $selection->event_starts_at === null ? null : self::startsIn($selection->event_starts_at, $localTime),
            'odds' => Odds::format($selection->odds),
            'hasResult' => $selection->result !== null,
            'buttons' => self::resultButtons($selection->result),
            'closingOdds' => $selection->closing_odds === null ? null : Odds::format($selection->closing_odds),
            'clv' => $clv === null ? null : [
                'label' => match (self::clvTone($clv)) {
                    'profit' => 'Beat the close',
                    'loss' => 'Missed the close',
                    'even' => 'Matched the close',
                }.' '.ClosingLineValue::formatPercent($clv),
                'tone' => self::clvTone($clv),
            ],
        ];
    }

    /**
     * "Starts in 2 days" for an event that hasn't started, so that a result set on the
     * wrong leg stands out; null once it has begun. Days are the user's calendar days:
     * a start later today counts in minutes or hours, rounded down.
     */
    public static function startsIn(CarbonInterface $startsAt, LocalTime $localTime): ?string
    {
        $now = $localTime->now();
        $start = $localTime->toLocal($startsAt);

        if ($start->lessThanOrEqualTo($now)) {
            return null;
        }

        $days = (int) $now->startOfDay()->diffInDays($start->startOfDay());
        $minutes = max(1, (int) $now->diffInMinutes($start));

        return 'Starts '.match (true) {
            $days === 1 => 'tomorrow',
            $days > 1 => "in {$days} days",
            $minutes < 60 => "in {$minutes} ".Str::plural('minute', $minutes),
            default => 'in '.intdiv($minutes, 60).' '.Str::plural('hour', intdiv($minutes, 60)),
        };
    }

    /**
     * The tone of a CLV as shown, so one that rounds to 0.0% is even.
     *
     * @return 'profit'|'loss'|'even'
     */
    private static function clvTone(string $clv): string
    {
        $percent = ClosingLineValue::formatPercent($clv);

        return match (true) {
            str_starts_with($percent, '+') => 'profit',
            $percent === '0.0%' => 'even',
            default => 'loss',
        };
    }

    /**
     * @return list<array{label: string, value: string, isEditable?: bool}>
     */
    private static function facts(Bet $bet, Currency $baseCurrency, LocalTime $localTime, ?string $stakeOn): array
    {
        $inBaseCurrency = $bet->currency !== $baseCurrency;
        $rate = $inBaseCurrency ? ', rate '.Decimal::normalize($bet->exchange_rate) : '';
        $stake = Money::format($bet->stake, $bet->currency)
            .($inBaseCurrency ? ' ≈ '.Money::format(Money::convert($bet->stake, $bet->exchange_rate), $baseCurrency) : '')
            .($bet->is_free_bet ? ' · free bet' : '')
            .($stakeOn === null ? '' : " · {$stakeOn} still on");
        $sports = $bet->selections->map(fn (Selection $selection): string => $selection->sport->name)->unique()->implode(', ');

        $facts = [
            ['label' => 'Bookmaker', 'value' => "{$bet->bookmaker->name} ({$bet->currency->value}{$rate})"],
            ['label' => 'Stake', 'value' => $stake],
            $bet->selections->count() > 1 ? ['label' => 'Total odds', 'value' => Odds::format($bet->total_odds)] : null,
            ['label' => 'Placed', 'value' => self::formatDateTime($bet->placed_at, $localTime)],
            $bet->settled_at === null ? null : ['label' => 'Settled', 'value' => self::formatDateTime($bet->settled_at, $localTime), 'isEditable' => true],
            ['label' => 'Sport', 'value' => $sports],
            $bet->tipster === null ? null : ['label' => 'Tipster', 'value' => $bet->tipster->name],
            $bet->tags->isEmpty() ? null : ['label' => 'Tags', 'value' => $bet->tags->map(fn (Tag $tag): string => $tag->name)->sort()->implode(' · ')],
            $bet->probability === null ? null : ['label' => 'Probability', 'value' => BetValue::formatPercent($bet->probability)],
            $bet->bet_value === null ? null : ['label' => 'Bet value', 'value' => BetValue::formatPercent($bet->bet_value)],
        ];

        return array_values(array_filter($facts));
    }
}
