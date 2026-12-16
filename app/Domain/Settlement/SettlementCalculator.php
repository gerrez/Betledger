<?php

namespace App\Domain\Settlement;

use App\Domain\Decimal;
use InvalidArgumentException;
use LogicException;

/**
 * Settlement rules from docs/spec.md: selection factors, the bet factor, when a bet is
 * settled, and payout/profit for cash and free bets.
 */
final class SettlementCalculator
{
    /**
     * A bet is settled as soon as any selection is lost, or once every selection has a
     * result.
     *
     * @param  list<Leg>  $legs
     */
    public function isSettled(array $legs): bool
    {
        $this->assertHasLegs($legs);

        if ($this->hasLostLeg($legs)) {
            return true;
        }

        foreach ($legs as $leg) {
            if ($leg->isPending()) {
                return false;
            }
        }

        return true;
    }

    /**
     * The bet factor: the product of the selection factors, or 0 when any selection
     * is lost. Null while the bet is not settled.
     *
     * @param  list<Leg>  $legs
     */
    public function factor(array $legs): ?string
    {
        if (! $this->isSettled($legs)) {
            return null;
        }

        if ($this->hasLostLeg($legs)) {
            return '0';
        }

        $factor = '1';

        foreach ($legs as $leg) {
            $factor = Decimal::multiply($factor, (string) $leg->factor());
        }

        return Decimal::normalize($factor);
    }

    /**
     * Settle a bet, or return null when it is not settled yet. A bet the user cashed out
     * is settled by its cash out, whatever its selections' results.
     *
     * After partial cash outs, the stake still on settles by the results and the bet
     * pays the amounts already taken plus what that stake pays; the factor stays the one
     * of the results. A cash out of the rest pays the amounts taken plus its own amount.
     * Profit is by the usual formulas on the whole stake.
     *
     * @param  int  $stake  minor units
     * @param  list<Leg>  $legs
     * @param  int|null  $cashOutAmount  minor units, null when the bet isn't cashed out
     * @param  CashedOut  $cashedOut  what partial cash outs took out of the bet
     */
    public function settle(int $stake, bool $isFreeBet, array $legs, ?int $cashOutAmount = null, CashedOut $cashedOut = new CashedOut): ?Settlement
    {
        $remainingStake = $this->remainingStake($stake, $cashedOut);

        if ($cashOutAmount !== null) {
            return $this->cashOut($stake, $isFreeBet, $cashedOut->amount + $cashOutAmount);
        }

        $factor = $this->factor($legs);

        if ($factor === null) {
            return null;
        }

        $payout = $cashedOut->amount + $this->payout($remainingStake, $factor, $isFreeBet);

        return new Settlement($factor, $payout, $this->profit($stake, $payout, $isFreeBet));
    }

    /**
     * The stake still on after partial cash outs. Something must stay on: cashing out
     * all of it is a cash out.
     *
     * @param  int  $stake  minor units
     * @return int minor units
     */
    public function remainingStake(int $stake, CashedOut $cashedOut): int
    {
        $this->assertValidStake($stake);

        if ($cashedOut->stake >= $stake) {
            throw new InvalidArgumentException('Partial cash outs must leave part of the stake on.');
        }

        return $stake - $cashedOut->stake;
    }

    /**
     * Settle a bet the user cashed out: it pays the cash-out amount, whatever its
     * selections' results. Profit follows as for any payout. The factor is the one that
     * pays that amount by the payout formula (cash bet: amount ÷ stake; free bet:
     * 1 + amount ÷ stake), unrounded, so statistics never count a cashed-out free bet as
     * a lost one.
     *
     * @param  int  $stake  minor units
     * @param  int  $amount  minor units: what the bookmaker paid for the cash out
     */
    public function cashOut(int $stake, bool $isFreeBet, int $amount): Settlement
    {
        $profit = $this->profit($stake, $amount, $isFreeBet);
        $ratio = Decimal::divide((string) $amount, (string) $stake);

        return new Settlement(Decimal::normalize($isFreeBet ? Decimal::add('1', $ratio) : $ratio), $amount, $profit);
    }

    /**
     * What an open bet pays if every pending selection wins, given the results its
     * other selections already have, with the amounts partial cash outs already took.
     *
     * @param  int  $stake  minor units
     * @param  list<Leg>  $legs
     */
    public function ifPendingWin(int $stake, bool $isFreeBet, array $legs, CashedOut $cashedOut = new CashedOut): Settlement
    {
        $this->assertHasLegs($legs);

        $legs = array_map(fn (Leg $leg): Leg => $leg->isPending() ? new Leg($leg->odds, SelectionResult::Won) : $leg, $legs);

        return $this->settle($stake, $isFreeBet, $legs, cashedOut: $cashedOut) ?? throw new LogicException('A bet whose selections all have results is settled.');
    }

    /**
     * Cash bet: stake × factor. Free bet (stake not returned): stake × max(factor − 1, 0).
     * Rounded half up to whole minor units, once.
     *
     * @param  int  $stake  minor units
     * @return int minor units
     */
    public function payout(int $stake, string $factor, bool $isFreeBet): int
    {
        $this->assertValidStake($stake);

        if (Decimal::compare($factor, '0') < 0) {
            throw new InvalidArgumentException("[{$factor}] is not a valid bet factor.");
        }

        $multiplier = $isFreeBet ? Decimal::max(Decimal::subtract($factor, '1'), '0') : $factor;

        return Decimal::toInteger(Decimal::multiply((string) $stake, $multiplier));
    }

    /**
     * Cash bet: payout − stake. Free bet: the payout itself. Also used when the user
     * replaces the calculated payout with the amount actually paid.
     *
     * @param  int  $stake  minor units
     * @param  int  $payout  minor units
     * @return int minor units
     */
    public function profit(int $stake, int $payout, bool $isFreeBet): int
    {
        $this->assertValidStake($stake);

        if ($payout < 0) {
            throw new InvalidArgumentException('The payout cannot be negative.');
        }

        return $isFreeBet ? $payout : $payout - $stake;
    }

    /**
     * Any lost selection loses the whole bet, whatever the others' results.
     *
     * @param  list<Leg>  $legs
     */
    private function hasLostLeg(array $legs): bool
    {
        foreach ($legs as $leg) {
            if ($leg->result === SelectionResult::Lost) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<Leg>  $legs
     */
    private function assertHasLegs(array $legs): void
    {
        if ($legs === []) {
            throw new InvalidArgumentException('A bet needs at least one selection.');
        }
    }

    private function assertValidStake(int $stake): void
    {
        if ($stake <= 0) {
            throw new InvalidArgumentException('The stake must be greater than zero.');
        }
    }
}
