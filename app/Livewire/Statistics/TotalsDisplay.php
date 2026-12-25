<?php

namespace App\Livewire\Statistics;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\Statistics\Totals;

/**
 * Statistics totals as the statistics page shows them: amounts (with the currency symbol,
 * or without it in the breakdown, whose heading names the base currency once), ratios as
 * percentages, and "—" for a ratio with nothing to divide by.
 */
final readonly class TotalsDisplay
{
    /** Shown for a ratio or average there is nothing to compute from. */
    public const NONE = '—';

    /** The ROI, either way, at which an odds-range bar is full width: 25 %. */
    public const FULL_BAR_ROI = '0.25';

    /**
     * @param  'profit'|'loss'|'even'  $roiTone
     * @param  string  $roiBar  the width of the ROI bar, a CSS percentage ("27.2%")
     * @param  'profit'|'loss'|'even'  $clvTone
     * @param  string  $beatCloseBar  the width of the beat-the-close bar, a CSS percentage
     */
    private function __construct(
        public int $settledBets,
        public int $openBets,
        public Amount $profit,
        public Amount $turnover,
        public string $roi,
        public string $roiTone,
        public string $roiBar,
        public string $strikeRate,
        public string $breakEvenStrikeRate,
        public string $averageOdds,
        public string $medianOdds,
        public string $averageClv,
        public string $clvTone,
        public int $clvBets,
        public int $beatCloseBets,
        public string $beatCloseRate,
        public string $beatCloseBar,
        public Amount $openStake,
    ) {}

    public static function fromTotals(Totals $totals, Currency $currency, bool $withSymbol = true): self
    {
        $roi = $totals->roi === null ? self::NONE : Percent::format($totals->roi, signed: true);
        $averageClv = $totals->averageClv === null ? self::NONE : Percent::format($totals->averageClv, signed: true);

        return new self(
            settledBets: $totals->settledBets,
            openBets: $totals->openBets,
            profit: Amount::of($totals->profit, $currency, signed: true, withSymbol: $withSymbol),
            turnover: Amount::of($totals->turnover, $currency, withSymbol: $withSymbol),
            roi: $roi,
            roiTone: self::tone($roi),
            roiBar: self::roiBar($totals->roi),
            strikeRate: $totals->strikeRate === null ? self::NONE : Percent::format($totals->strikeRate),
            breakEvenStrikeRate: $totals->breakEvenStrikeRate === null ? self::NONE : Percent::format($totals->breakEvenStrikeRate),
            averageOdds: $totals->averageOdds === null ? self::NONE : Decimal::round($totals->averageOdds, 2),
            medianOdds: $totals->medianOdds === null ? self::NONE : Decimal::round($totals->medianOdds, 2),
            averageClv: $averageClv,
            clvTone: self::tone($averageClv),
            clvBets: $totals->clvBets,
            beatCloseBets: $totals->beatCloseBets,
            beatCloseRate: $totals->beatCloseRate === null ? self::NONE : Percent::format($totals->beatCloseRate, places: 0),
            beatCloseBar: $totals->beatCloseRate === null ? '0%' : Percent::format($totals->beatCloseRate),
            openStake: Amount::of($totals->openStake, $currency),
        );
    }

    /**
     * The tone of a signed figure as shown, so one that rounds to 0 (0.0%) is even.
     *
     * @return 'profit'|'loss'|'even'
     */
    public static function tone(string $figure): string
    {
        return match (true) {
            str_starts_with($figure, '+') => 'profit',
            str_starts_with($figure, Money::MINUS) => 'loss',
            default => 'even',
        };
    }

    /**
     * The width of a ROI bar: in proportion to the ROI, full at FULL_BAR_ROI or more.
     */
    private static function roiBar(?string $roi): string
    {
        if ($roi === null) {
            return '0%';
        }

        $share = Decimal::divide(ltrim($roi, '-'), self::FULL_BAR_ROI);

        return Decimal::compare($share, '1') >= 0 ? '100%' : Percent::format($share);
    }
}
