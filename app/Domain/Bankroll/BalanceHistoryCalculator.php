<?php

namespace App\Domain\Bankroll;

use App\Domain\Statistics\Period;
use Carbon\CarbonImmutable;

/**
 * The total balance over time, by the rules of the total balance on the Bankroll page
 * (BankrollCalculator), so a history that ends today ends on that total: the accounts that
 * count in the total, with all their bets, each at its current exchange rate, for the past
 * too. What is dated after today counts today, since the Bankroll page counts it already.
 */
final class BalanceHistoryCalculator
{
    /**
     * The history from the first day to the last (null: no limit), but not from before any
     * money moved nor beyond today. The period of its points follows from those days, as
     * for profit over time. Null when no money had moved by the last day, or the range
     * starts after today.
     *
     * @param  list<BookmakerAccount>  $accounts  their sums of deposits, withdrawals and transfers aren't used
     * @param  list<Movement>  $movements  all of the user's
     * @param  list<DatedBet>  $bets  all of the user's
     * @param  CarbonImmutable  $today  the user's today
     */
    public function history(array $accounts, array $movements, array $bets, CarbonImmutable $today, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?BalanceHistory
    {
        $balances = $this->countedAccounts($accounts, $bets);
        $movementsByDay = [];
        $betsByDay = [];
        $lastDay = $today->toDateString();

        foreach ($movements as $movement) {
            if (isset($balances[$movement->accountId])) {
                $movementsByDay[min($movement->day, $lastDay)][] = $movement;
            }
        }

        foreach ($bets as $bet) {
            $balance = $balances[$bet->accountId] ?? null;

            foreach ($balance === null ? [] : $bet->changes($balance->inBaseCurrency) as $day => $change) {
                $day = min($day, $lastDay);
                $betsByDay[$day][$bet->accountId] = ($betsByDay[$day][$bet->accountId] ?? 0) + $change;
            }
        }

        $days = array_keys($movementsByDay + $betsByDay);
        sort($days);

        if ($days === []) {
            return null;
        }

        $firstDay = CarbonImmutable::parse($days[0]);
        $from = $firstDay->max($from ?? $firstDay);
        $to = $today->min($to ?? $today);

        if ($from->greaterThan($to)) {
            return null;
        }

        $next = 0;
        // Adds up the days not added yet, up to the given one, and returns what was
        // deposited and withdrawn on them.
        $addUpTo = function (string $last) use (&$next, $days, $balances, $movementsByDay, $betsByDay): array {
            $sums = [MovementType::Deposit->value => 0, MovementType::Withdrawal->value => 0];

            for (; $next < count($days) && $days[$next] <= $last; $next++) {
                foreach ($betsByDay[$days[$next]] ?? [] as $accountId => $change) {
                    $balances[$accountId]->addBets($change);
                }

                foreach ($movementsByDay[$days[$next]] ?? [] as $movement) {
                    $balance = $balances[$movement->accountId];
                    $balance->move($movement->type, $movement->amount);

                    if (isset($sums[$movement->type->value])) {
                        $sums[$movement->type->value] += $balance->converted($movement->amount);
                    }
                }
            }

            return $sums;
        };

        $addUpTo($from->subDay()->toDateString());
        $hasEarlier = $next > 0;
        $opening = $this->total($balances);
        $period = Period::forRange($from, $to);
        $points = [];

        for ($start = $period->start($from); $start->lessThanOrEqualTo($to); $start = $period->next($start)) {
            $sums = $addUpTo($period->next($start)->subDay()->min($to)->toDateString());
            $points[] = new BalancePoint($start, $this->total($balances), $sums[MovementType::Deposit->value], $sums[MovementType::Withdrawal->value]);
        }

        return new BalanceHistory($period, $from, $to, $opening, $hasEarlier, $points, count($balances) < count($accounts));
    }

    /**
     * An empty balance for each account that counts in the total, by account id.
     *
     * @param  list<BookmakerAccount>  $accounts
     * @param  list<DatedBet>  $bets
     * @return array<int, AccountBalance>
     */
    private function countedAccounts(array $accounts, array $bets): array
    {
        $currencies = [];

        foreach ($bets as $bet) {
            $currencies[$bet->accountId][$bet->currency->value] = true;
        }

        $balances = [];

        foreach ($accounts as $account) {
            if ($account->countsInTotal) {
                $balances[$account->id] = new AccountBalance($account, inBaseCurrency: array_diff_key($currencies[$account->id] ?? [], [$account->currency->value => true]) !== []);
            }
        }

        return $balances;
    }

    /**
     * @param  array<int, AccountBalance>  $balances
     */
    private function total(array $balances): int
    {
        return array_sum(array_map(fn (AccountBalance $balance): int => $balance->inBase(), $balances));
    }
}
