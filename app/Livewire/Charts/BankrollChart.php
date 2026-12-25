<?php

namespace App\Livewire\Charts;

use App\Domain\Amount;
use App\Domain\Bankroll\BalanceHistory;
use App\Domain\Bankroll\BalancePoint;
use App\Domain\Currency;
use App\Domain\Money;
use Illuminate\Support\Str;

/**
 * The bankroll balance over time as the Charts page draws it: a line through the total
 * balance at the end of each period, from the balance before the range, with a mark where
 * money was deposited or withdrawn. The first and last balance also show as text.
 */
final readonly class BankrollChart
{
    /**
     * @param  Amount|null  $opening  the balance before the range; null when there was no money yet
     * @param  string  $from  the first day of the range
     * @param  string  $to  the day of the last balance
     * @param  bool  $leavesAccountsOut  whether any account is left out of the total
     */
    private function __construct(
        public LineChart $line,
        public ?Amount $opening,
        public string $from,
        public Amount $last,
        public string $to,
        public bool $leavesAccountsOut,
    ) {}

    /**
     * The chart for a history, or null without one (no money moved yet).
     */
    public static function fromHistory(?BalanceHistory $history, Currency $currency): ?self
    {
        if ($history === null) {
            return null;
        }

        $last = Amount::of($history->points[count($history->points) - 1]->balance, $currency);
        $to = $history->to->format('j M Y');
        $period = $history->period->value;

        return new self(
            line: LineChart::through(
                array_map(fn (BalancePoint $point): array => [
                    ...LineChart::periodPoint($history->period, $point->start, $point->balance, $currency, signed: false),
                    'marks' => self::marks($point, $currency),
                ], $history->points),
                caption: "Balance at the end of each {$period}",
                description: "Total bankroll balance by {$period}: {$last->text} on {$to}",
                headings: [Str::ucfirst($period), 'Balance', 'Deposits and withdrawals'],
                start: $history->opening,
                fitsValues: true,
            ),
            opening: $history->hasEarlier ? Amount::of($history->opening, $currency) : null,
            from: $history->from->format('j M Y'),
            last: $last,
            to: $to,
            leavesAccountsOut: $history->leavesAccountsOut,
        );
    }

    /**
     * @return list<array{isUp: bool, amount: string, text: string}>
     */
    private static function marks(BalancePoint $point, Currency $currency): array
    {
        $deposits = Money::format($point->deposits, $currency);
        $withdrawals = Money::format($point->withdrawals, $currency);

        return [
            ...($point->deposits === 0 ? [] : [['isUp' => true, 'amount' => $deposits, 'text' => "Deposited {$deposits}"]]),
            ...($point->withdrawals === 0 ? [] : [['isUp' => false, 'amount' => $withdrawals, 'text' => "Withdrawn {$withdrawals}"]]),
        ];
    }
}
