<?php

namespace App\Livewire\Statistics;

use App\Domain\Amount;
use App\Domain\Currency;
use App\Domain\Statistics\BetFigures;
use App\Domain\Statistics\Drawdown;
use App\Domain\Statistics\RiskFigures;
use App\Domain\Statistics\Streak;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Risk figures as the statistics page's Risk panel shows them: one tile per figure, with
 * amounts in the base currency and a fall shown as a negative amount. The biggest win and
 * loss carry their bet's id so the tile can link to it.
 */
final class RiskDisplay
{
    /**
     * @return list<array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string, betId: int|null}>
     */
    public static function tiles(RiskFigures $risk, Currency $currency): array
    {
        return [
            self::drawdownTile('Max drawdown', $risk->maxDrawdown, $currency, fn (Drawdown $drawdown): string => self::period($drawdown->peakAt, $drawdown->lowAt), 'Never below an earlier peak'),
            self::drawdownTile('Current drawdown', $risk->currentDrawdown, $currency, fn (Drawdown $drawdown): string => $drawdown->peakAt === null ? 'Below the start' : 'Since the peak on '.$drawdown->peakAt->format('j M Y'), 'At the peak'),
            self::tile('Longest winning streak', (string) $risk->longestWinningStreak, 'even', 'wins in a row'),
            self::tile('Longest losing streak', (string) $risk->longestLosingStreak, 'even', 'losses in a row'),
            self::tile('Current streak', self::streak($risk->currentStreak), 'even', 'pushes skipped'),
            self::betTile('Biggest win', $risk->biggestWin, $currency, 'No winning bets'),
            self::betTile('Biggest loss', $risk->biggestLoss, $currency, 'No losing bets'),
            self::tile('Average stake', $risk->averageStake === null ? TotalsDisplay::NONE : Amount::of($risk->averageStake, $currency)->text, 'even', 'settled cash bets'),
        ];
    }

    /**
     * @param  callable(Drawdown): string  $describe
     * @return array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string, betId: int|null}
     */
    private static function drawdownTile(string $label, ?Drawdown $drawdown, Currency $currency, callable $describe, string $none): array
    {
        return $drawdown === null
            ? self::amountTile($label, Amount::of(0, $currency), $none)
            : self::amountTile($label, Amount::of(-$drawdown->amount, $currency, signed: true), $describe($drawdown));
    }

    /**
     * @return array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string, betId: int|null}
     */
    private static function betTile(string $label, ?BetFigures $bet, Currency $currency, string $none): array
    {
        if ($bet === null || $bet->profit === null) {
            return self::tile($label, TotalsDisplay::NONE, 'even', $none);
        }

        return self::amountTile($label, Amount::of($bet->profit, $currency, signed: true), $bet->eventAt?->format('j M Y') ?? '', $bet->betId);
    }

    /**
     * @return array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string, betId: int|null}
     */
    private static function amountTile(string $label, Amount $amount, string $sub, ?int $betId = null): array
    {
        return self::tile($label, $amount->text, $amount->tone, $sub, $betId);
    }

    /**
     * @param  'profit'|'loss'|'even'  $tone
     * @return array{label: string, value: string, tone: 'profit'|'loss'|'even', sub: string, betId: int|null}
     */
    private static function tile(string $label, string $value, string $tone, string $sub, ?int $betId = null): array
    {
        return ['label' => $label, 'value' => $value, 'tone' => $tone, 'sub' => $sub, 'betId' => $betId];
    }

    private static function streak(?Streak $streak): string
    {
        if ($streak === null) {
            return TotalsDisplay::NONE;
        }

        return $streak->length.' '.Str::plural($streak->isWinning ? 'win' : 'loss', $streak->length);
    }

    /**
     * "1 Oct – 8 Oct 2026", the year once when both are in the same one; "Start – 8 Oct
     * 2026" when the peak is the start.
     */
    private static function period(?CarbonImmutable $from, CarbonImmutable $to): string
    {
        $start = match (true) {
            $from === null => 'Start',
            $from->year === $to->year => $from->format('j M'),
            default => $from->format('j M Y'),
        };

        return $start.' – '.$to->format('j M Y');
    }
}
