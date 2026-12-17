<?php

namespace App\Livewire\Bankroll;

use App\Domain\Amount;
use App\Domain\Bankroll\BankrollFigures;
use App\Domain\Money;
use App\Domain\Percent;
use App\Livewire\Statistics\TotalsDisplay;

/**
 * Bankroll figures as the bankroll page shows them: amounts with their currency symbol
 * (rows can be in different currencies), profit and ROI with a sign, and "—" for a ROI
 * without turnover.
 */
final readonly class FiguresDisplay
{
    /**
     * @param  'profit'|'loss'|'even'  $roiTone
     * @param  'loss'|'even'  $balanceTone
     */
    private function __construct(
        public string $bets,
        public Amount $openStake,
        public string $openBets,
        public Amount $turnover,
        public Amount $profit,
        public string $roi,
        public string $roiTone,
        public Amount $balance,
        public string $balanceTone,
    ) {}

    public static function fromFigures(BankrollFigures $figures): self
    {
        $roi = $figures->roi === null ? TotalsDisplay::NONE : Percent::format($figures->roi, signed: true);

        return new self(
            bets: $figures->openBets > 0 ? "{$figures->bets} · {$figures->openBets} open" : (string) $figures->bets,
            openStake: Amount::of($figures->openStake, $figures->currency),
            openBets: $figures->openBets === 1 ? '1 open bet' : "{$figures->openBets} open bets",
            turnover: Amount::of($figures->turnover, $figures->currency),
            profit: Amount::of($figures->profit, $figures->currency, signed: true),
            roi: $roi,
            roiTone: match (true) {
                str_starts_with($roi, '+') => 'profit',
                str_starts_with($roi, Money::MINUS) => 'loss',
                default => 'even',
            },
            balance: Amount::of($figures->balance, $figures->currency),
            balanceTone: $figures->balance < 0 ? 'loss' : 'even',
        );
    }
}
