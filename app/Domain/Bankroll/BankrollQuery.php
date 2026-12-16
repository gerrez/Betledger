<?php

namespace App\Domain\Bankroll;

use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SettlementCalculator;
use App\Domain\TransactionType;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;

/**
 * Load a user's bankroll: their accounts (active first, then by name), the sums of
 * their transactions and transfers per account (aggregated in SQL) and their bets (one query, plus
 * one each for the selections the bet factor needs and the partial cash outs). Only the user's own data is ever read.
 */
final class BankrollQuery
{
    public function __construct(
        private BankrollCalculator $calculator,
        private SettlementCalculator $settlement,
    ) {}

    public function bankroll(User $user): Bankroll
    {
        return $this->calculator->calculate($this->accounts($user), $this->bets($user), $user->base_currency);
    }

    /**
     * @return list<BookmakerAccount>
     */
    private function accounts(User $user): array
    {
        /** @var array<int, array{deposits: int, withdrawals: int}> $sums */
        $sums = [];

        $rows = $user->bankrollTransactions()->getQuery()->toBase()
            ->selectRaw('bookmaker_id, type, sum(amount) as total')
            ->groupBy('bookmaker_id', 'type')
            ->get();

        foreach ($rows as $row) {
            $id = (int) $row->bookmaker_id;
            $key = $row->type === TransactionType::Deposit->value ? 'deposits' : 'withdrawals';
            $sums[$id] ??= ['deposits' => 0, 'withdrawals' => 0];
            $sums[$id][$key] += (int) $row->total;
        }

        $transfersOut = $this->transferSums($user, 'from_bookmaker_id', 'amount_out');
        $transfersIn = $this->transferSums($user, 'to_bookmaker_id', 'amount_in');

        $bookmakers = $user->bookmakers()->orderByDesc('is_active')->orderBy('name')->get();

        return array_values($bookmakers->map(fn (Bookmaker $bookmaker): BookmakerAccount => new BookmakerAccount(
            id: $bookmaker->id,
            name: $bookmaker->name,
            currency: $bookmaker->currency,
            exchangeRate: $bookmaker->exchange_rate,
            isActive: $bookmaker->is_active,
            deposits: $sums[$bookmaker->id]['deposits'] ?? 0,
            withdrawals: $sums[$bookmaker->id]['withdrawals'] ?? 0,
            type: $bookmaker->type,
            countsInTotal: $bookmaker->counts_in_total,
            transfersIn: $transfersIn[$bookmaker->id] ?? 0,
            transfersOut: $transfersOut[$bookmaker->id] ?? 0,
        ))->all());
    }

    /**
     * The sum of one side of the user's transfers per account, aggregated in SQL.
     *
     * @param  'from_bookmaker_id'|'to_bookmaker_id'  $account
     * @param  'amount_out'|'amount_in'  $amount
     * @return array<int, int> minor units of each account's currency, by account id
     */
    private function transferSums(User $user, string $account, string $amount): array
    {
        $sums = [];

        $rows = $user->bankrollTransfers()->getQuery()->toBase()
            ->selectRaw("{$account} as bookmaker_id, sum({$amount}) as total")
            ->groupBy($account)
            ->get();

        foreach ($rows as $row) {
            $sums[(int) $row->bookmaker_id] = (int) $row->total;
        }

        return $sums;
    }

    /**
     * @return list<BankrollBet>
     */
    private function bets(User $user): array
    {
        $bets = $user->bets()
            ->with(['selections:id,bet_id,odds,result', 'partialCashOuts:id,bet_id,stake,amount'])
            ->get(['id', 'bookmaker_id', 'type', 'stake', 'currency', 'exchange_rate', 'is_free_bet', 'total_odds', 'status', 'settled_at', 'profit', 'cash_out_amount']);

        return array_values($bets->map(function (Bet $bet): BankrollBet {
            $settled = $bet->isSettled();
            $legs = array_values($bet->selections->map(fn (Selection $selection): Leg => new Leg($selection->odds, $selection->result))->all());
            $cashedOut = $bet->cashedOut();

            return new BankrollBet(
                bookmakerId: $bet->bookmaker_id,
                currency: $bet->currency,
                stake: $bet->stake,
                profit: $settled ? $bet->profit : null,
                factor: $settled ? $this->settlement->settle($bet->stake, $bet->is_free_bet, $legs, $bet->cash_out_amount, $cashedOut)?->factor : null,
                exchangeRate: $bet->exchange_rate,
                type: $bet->type,
                isFreeBet: $bet->is_free_bet,
                totalOdds: $bet->total_odds,
                cashedOut: $cashedOut,
            );
        })->all());
    }
}
