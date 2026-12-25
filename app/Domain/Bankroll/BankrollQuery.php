<?php

namespace App\Domain\Bankroll;

use App\Domain\Settlement\CashedOut;
use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SettlementCalculator;
use App\Domain\TransactionType;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\PartialCashOut;
use App\Models\Selection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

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
        private BalanceHistoryCalculator $history,
    ) {}

    public function bankroll(User $user): Bankroll
    {
        return $this->calculator->calculate($this->accounts($user), $this->bets($user), $user->base_currency);
    }

    /**
     * The total balance over time between two days (null: no limit), from the same accounts,
     * transactions, transfers and bets as bankroll(), but by date.
     */
    public function balanceHistory(User $user, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?BalanceHistory
    {
        $accounts = array_values($user->bookmakers()->get()->map(fn (Bookmaker $bookmaker): BookmakerAccount => $this->account($bookmaker))->all());

        return $this->history->history($accounts, $this->movements($user), $this->datedBets($user), $user->localTime()->today(), $from, $to);
    }

    /**
     * @return list<Movement>
     */
    private function movements(User $user): array
    {
        $movements = [];

        foreach ($user->bankrollTransactions()->get(['bookmaker_id', 'type', 'amount', 'occurred_on']) as $transaction) {
            $type = $transaction->type === TransactionType::Deposit ? MovementType::Deposit : MovementType::Withdrawal;
            $movements[] = new Movement($transaction->bookmaker_id, $type, $transaction->occurred_on->toDateString(), $transaction->amount);
        }

        foreach ($user->bankrollTransfers()->get(['from_bookmaker_id', 'to_bookmaker_id', 'amount_out', 'amount_in', 'occurred_on']) as $transfer) {
            $day = $transfer->occurred_on->toDateString();
            $movements[] = new Movement($transfer->from_bookmaker_id, MovementType::TransferOut, $day, $transfer->amount_out);
            $movements[] = new Movement($transfer->to_bookmaker_id, MovementType::TransferIn, $day, $transfer->amount_in);
        }

        return $movements;
    }

    /**
     * @return list<DatedBet>
     */
    private function datedBets(User $user): array
    {
        $localTime = $user->localTime();
        $day = fn (Carbon $instant): string => $localTime->toLocal($instant)->toDateString();

        $bets = $user->bets()
            ->with('partialCashOuts:id,bet_id,stake,amount,cashed_out_at')
            ->get(['id', 'bookmaker_id', 'stake', 'currency', 'exchange_rate', 'is_free_bet', 'status', 'placed_at', 'event_at', 'settled_at', 'profit']);

        return array_values($bets->map(fn (Bet $bet): DatedBet => new DatedBet(
            accountId: $bet->bookmaker_id,
            currency: $bet->currency,
            stake: $bet->stake,
            profit: $bet->isSettled() ? $bet->profit : null,
            exchangeRate: $bet->exchange_rate,
            isFreeBet: $bet->is_free_bet,
            placedOn: $day($bet->placed_at),
            eventOn: $day($bet->event_at),
            settledOn: $bet->settled_at === null ? null : $day($bet->settled_at),
            partialCashOuts: array_values($bet->partialCashOuts->map(fn (PartialCashOut $partial): array => [
                'day' => $day($partial->cashed_out_at),
                'cashedOut' => new CashedOut($partial->stake, $partial->amount),
            ])->all()),
        ))->all());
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

        return array_values($bookmakers->map(fn (Bookmaker $bookmaker): BookmakerAccount => $this->account(
            $bookmaker,
            deposits: $sums[$bookmaker->id]['deposits'] ?? 0,
            withdrawals: $sums[$bookmaker->id]['withdrawals'] ?? 0,
            transfersIn: $transfersIn[$bookmaker->id] ?? 0,
            transfersOut: $transfersOut[$bookmaker->id] ?? 0,
        ))->all());
    }

    private function account(Bookmaker $bookmaker, int $deposits = 0, int $withdrawals = 0, int $transfersIn = 0, int $transfersOut = 0): BookmakerAccount
    {
        return new BookmakerAccount(
            id: $bookmaker->id,
            name: $bookmaker->name,
            currency: $bookmaker->currency,
            exchangeRate: $bookmaker->exchange_rate,
            isActive: $bookmaker->is_active,
            deposits: $deposits,
            withdrawals: $withdrawals,
            type: $bookmaker->type,
            countsInTotal: $bookmaker->counts_in_total,
            transfersIn: $transfersIn,
            transfersOut: $transfersOut,
        );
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
