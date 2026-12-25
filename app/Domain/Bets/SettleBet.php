<?php

namespace App\Domain\Bets;

use App\Domain\BetStatus;
use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Models\Bet;
use App\Models\Selection;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Apply selection results to a bet by the settlement rules in docs/spec.md: status,
 * payout, profit and settlement date follow from the results, settling is reversible,
 * and a settled bet's payout can be replaced with the amount the bookmaker actually
 * paid until a result changes. An open bet can be cashed out, which settles it with the
 * cash-out amount until the cash out is undone, or partly cashed out, which leaves the rest
 * of the stake on. A bet is settled when it becomes settled, or on the date given then, and
 * that date can be changed afterwards (SettlementDate says which dates are allowed). Callers
 * authorize the user first (BetPolicy::update).
 */
final class SettleBet
{
    public function __construct(private SettlementCalculator $calculator) {}

    /**
     * Give a selection a result, or clear it (null = pending), and settle its bet again.
     * Changing a result discards a manual payout; setting the result it already has
     * changes nothing.
     *
     * @param  CarbonInterface|null  $settledAt  when the bet was settled, if this settles it; null = now
     */
    public function setResult(Selection $selection, ?SelectionResult $result, ?CarbonInterface $settledAt = null): Bet
    {
        return DB::transaction(function () use ($selection, $result, $settledAt): Bet {
            if ($selection->result === $result) {
                return $selection->bet;
            }

            $selection->update(['result' => $result]);

            return $this->recalculate($selection->bet, $settledAt);
        });
    }

    /**
     * Clear the result of every selection, which makes the bet open again.
     */
    public function clearResults(Bet $bet): Bet
    {
        return DB::transaction(function () use ($bet): Bet {
            if ($bet->selections()->whereNotNull('result')->doesntExist()) {
                return $bet;
            }

            $bet->selections()->update(['result' => null]);

            return $this->recalculate($bet);
        });
    }

    /**
     * Replace a settled bet's calculated payout with the amount the bookmaker actually
     * paid (rounding, max-payout caps). Profit follows from it as for a calculated payout.
     *
     * @param  int  $payout  minor units of the bet's currency
     */
    public function overridePayout(Bet $bet, int $payout): Bet
    {
        if (! $bet->isSettled()) {
            throw new InvalidArgumentException('Only a settled bet can have a manual payout.');
        }

        if ($bet->isCashedOut()) {
            throw new InvalidArgumentException('A cashed-out bet pays its cash-out amount; change that instead.');
        }

        $bet->profit = $this->calculator->profit($bet->stake, $payout, $bet->is_free_bet);
        $bet->payout = $payout;
        $bet->payout_is_manual = true;
        $bet->save();

        return $bet;
    }

    /**
     * Go back from a manual payout to the calculated one.
     */
    public function discardManualPayout(Bet $bet): Bet
    {
        return $bet->payout_is_manual ? $this->recalculate($bet) : $bet;
    }

    /**
     * Cash out an open bet: it is settled now with the amount the bookmaker paid as its
     * payout, and results set on its selections later don't change that. On a bet that
     * is already cashed out, this changes the amount and keeps the settlement date.
     *
     * @param  int  $amount  minor units of the bet's currency, 0 or more
     * @param  CarbonInterface|null  $settledAt  when an open bet was cashed out; null = now
     */
    public function cashOut(Bet $bet, int $amount, ?CarbonInterface $settledAt = null): Bet
    {
        if (! $bet->canBeCashedOut()) {
            throw new InvalidArgumentException('Only an open bet can be cashed out.');
        }

        if ($amount < 0) {
            throw new InvalidArgumentException('The cash-out amount cannot be negative.');
        }

        $bet->cash_out_amount = $amount;

        return $this->recalculate($bet, $settledAt);
    }

    /**
     * Undo a cash out: the bet is settled by its selections' results again, so it is
     * open again unless they settle it.
     */
    public function undoCashOut(Bet $bet): Bet
    {
        if (! $bet->isCashedOut()) {
            return $bet;
        }

        $bet->cash_out_amount = null;

        return $this->recalculate($bet);
    }

    /**
     * Cash out part of an open bet: the bookmaker paid `amount` and the user keeps
     * `remainingStake` on, which settles by the results. Recorded now, as its own entry.
     *
     * @param  int  $amount  minor units of the bet's currency, 0 or more
     * @param  int  $remainingStake  minor units: the stake still on afterwards, above 0 and below the stake on now
     */
    public function partialCashOut(Bet $bet, int $amount, int $remainingStake): Bet
    {
        if (! $bet->canBePartlyCashedOut()) {
            throw new InvalidArgumentException('Only an open bet can be partly cashed out.');
        }

        if ($amount < 0) {
            throw new InvalidArgumentException('The cash-out amount cannot be negative.');
        }

        $stakeOn = $bet->load('partialCashOuts')->remainingStake();

        if ($remainingStake <= 0 || $remainingStake >= $stakeOn) {
            throw new InvalidArgumentException('The stake left on must be above 0 and below the stake on now.');
        }

        return DB::transaction(function () use ($bet, $amount, $remainingStake, $stakeOn): Bet {
            $bet->partialCashOuts()->create([
                'amount' => $amount,
                'stake' => $stakeOn - $remainingStake,
                'cashed_out_at' => now(),
            ]);

            return $this->recalculate($bet);
        });
    }

    /**
     * Undo the latest partial cash out: its stake is on again. A bet cashed out since
     * has to have that undone first, since its amount is for the stake on at the time.
     */
    public function undoPartialCashOut(Bet $bet): Bet
    {
        if ($bet->isCashedOut()) {
            throw new InvalidArgumentException('Undo the cash out of the rest first.');
        }

        return DB::transaction(function () use ($bet): Bet {
            $latest = $bet->partialCashOuts()->reorder()->latest('cashed_out_at')->latest('id')->first();

            if ($latest === null) {
                return $bet;
            }

            $latest->delete();

            return $this->recalculate($bet);
        });
    }

    /**
     * Correct when a settled bet was settled. Results, payout (a manual one too) and
     * profit stay; the event date follows, since a cash out counts on it.
     */
    public function changeSettledAt(Bet $bet, CarbonInterface $settledAt): Bet
    {
        if (! $bet->isSettled()) {
            throw new InvalidArgumentException('Only a settled bet has a settlement date.');
        }

        $bet->settled_at = $this->allowedSettledAt($bet, $settledAt);
        $bet->syncEventAt()->save();

        return $bet;
    }

    /**
     * Status, payout, profit and settlement date from the cash out, or else from the
     * selections' results, with what partial cash outs took, discarding a manual payout.
     * A bet that becomes settled is settled now, or on the date given; one that was already
     * settled keeps its settlement date; one that is no longer settled is open again. The
     * event date follows, since a cash out can move it.
     */
    public function recalculate(Bet $bet, ?CarbonInterface $settledAt = null): Bet
    {
        // A cash out settles the bet whatever its results.
        $legs = $bet->isCashedOut() ? [] : $bet->load('selections')->selections
            ->map(fn (Selection $selection): Leg => new Leg($selection->odds, $selection->result))
            ->all();
        $cashedOut = $bet->load('partialCashOuts')->cashedOut();
        $settlement = $this->calculator->settle($bet->stake, $bet->is_free_bet, array_values($legs), $bet->cash_out_amount, $cashedOut);

        $bet->status = $settlement === null ? BetStatus::Open : BetStatus::Settled;
        $bet->settled_at = match (true) {
            $settlement === null => null,
            $bet->settled_at !== null => $bet->settled_at,
            $settledAt !== null => $this->allowedSettledAt($bet, $settledAt),
            default => now(),
        };
        $bet->payout = $settlement?->payout;
        $bet->profit = $settlement?->profit;
        $bet->payout_is_manual = false;
        $bet->syncEventAt()->save();

        return $bet;
    }

    /**
     * @throws InvalidArgumentException when the bet can't have been settled then
     */
    private function allowedSettledAt(Bet $bet, CarbonInterface $settledAt): Carbon
    {
        $problem = SettlementDate::problem($settledAt, $bet->placed_at, now());

        if ($problem !== null) {
            throw new InvalidArgumentException($problem);
        }

        // A typed time is to the minute: one in the minute the bet was placed is that moment.
        return Carbon::instance($settledAt)->utc()->max($bet->placed_at);
    }
}
