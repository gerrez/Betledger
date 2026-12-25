<?php

namespace Tests\Feature\Bankroll;

use App\Domain\Bankroll\BalanceHistory;
use App\Domain\Bankroll\BalancePoint;
use App\Domain\Bankroll\BankrollQuery;
use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Models\BankrollTransaction;
use App\Models\BankrollTransfer;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\Sport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\BetFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BalanceHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sport $sport;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-21 15:00:00');
        $this->user = User::factory()->create(['base_currency' => Currency::Eur, 'timezone' => 'Europe/Copenhagen']);
        $this->sport = Sport::factory()->for($this->user)->create();
    }

    /**
     * Accounts in two currencies at rates that round, one with bets in another currency than
     * its own, one inactive and one left out of the total, with every kind of bet, also dated
     * in the future: whatever the range, a history that ends today ends on the page's total.
     */
    public function test_the_last_point_equals_the_total_on_the_bankroll_page(): void
    {
        $euro = $this->account();
        $krone = $this->account(Currency::Dkk, '0.13413377');
        $mixed = $this->account(Currency::Gbp, '1.17333333');
        $inactive = Bookmaker::factory()->for($this->user)->inactive()->create();
        $leftOut = Bookmaker::factory()->for($this->user)->virtual()->create(['counts_in_total' => false]);

        foreach ([$euro, $krone, $mixed, $inactive] as $account) {
            BankrollTransaction::factory()->forBookmaker($account)->deposit(33333)->create(['occurred_on' => '2026-03-01']);
            BankrollTransaction::factory()->forBookmaker($account)->deposit(7)->create(['occurred_on' => '2026-10-20']);
            BankrollTransaction::factory()->forBookmaker($account)->withdrawal(1111)->create(['occurred_on' => '2026-10-02']);
            BankrollTransaction::factory()->forBookmaker($account)->deposit(501)->create(['occurred_on' => '2026-12-24']);

            foreach (['2026-04-03 12:00', '2026-10-01 23:30', '2026-10-19 12:00', '2026-11-05 12:00'] as $placedAt) {
                foreach ([false, true] as $isFreeBet) {
                    $attributes = ['placed_at' => $placedAt, 'stake' => 1337, 'is_free_bet' => $isFreeBet];
                    $this->bet($account, '2.37')->create($attributes);
                    $this->bet($account, '2.37')->settled(SelectionResult::Won)->create($attributes);
                    $this->bet($account, '1.91')->settled(SelectionResult::HalfLost)->create($attributes);
                    $this->bet($account, '2.37')->cashedOut(1501)->create($attributes);
                    $this->bet($account, '2.37')->partlyCashedOut(401, 333)->create($attributes);
                    $this->bet($account, '2.37')->partlyCashedOut(401, 333)->settled(SelectionResult::Won)->create($attributes);
                }
            }
        }

        $this->bet($mixed, '2.05')->create(['placed_at' => '2026-10-10 12:00', 'stake' => 999, 'currency' => Currency::Sek, 'exchange_rate' => '0.08777777']);
        $this->bet($mixed, '2.05')->partlyCashedOut(333, 222)->settled(SelectionResult::Won)->create(['placed_at' => '2026-10-10 12:00', 'stake' => 999, 'currency' => Currency::Sek, 'exchange_rate' => '0.08777777']);
        $this->bet($euro)->create(['stake' => 5000])->delete();
        $this->bet($leftOut)->create(['stake' => 700]);
        BankrollTransfer::factory()->between($euro, $krone, 1234, 9211)->create(['occurred_on' => '2026-10-03']);
        BankrollTransfer::factory()->between($mixed, $leftOut, 1000, 1170)->create(['occurred_on' => '2026-10-04']);

        $total = app(BankrollQuery::class)->bankroll($this->user)->total->balance;

        foreach ([null, '2026-05-01', '2026-10-01', '2026-10-21'] as $from) {
            $history = $this->history($from);
            $this->assertSame($total, $history->points[count($history->points) - 1]->balance, "From {$from}");
        }
    }

    /**
     * 23:30 UTC on 5 October is 01:30 on the 6th in Copenhagen; the bet is decided at noon on
     * the 8th and its result entered on the 20th.
     */
    public function test_bets_count_on_the_users_local_days(): void
    {
        $account = $this->account();
        BankrollTransaction::factory()->forBookmaker($account)->deposit(10000)->create(['occurred_on' => '2026-10-05']);
        $bet = $this->bet($account, '2.00')->settled(SelectionResult::Won)->create(['placed_at' => '2026-10-05 23:30:00', 'stake' => 1000]);
        $bet->selections()->update(['event_starts_at' => '2026-10-08 12:00:00']);
        $bet->syncEventAt()->forceFill(['settled_at' => '2026-10-20 12:00:00'])->save();

        $balances = array_map(fn (BalancePoint $point): int => $point->balance, $this->history(to: '2026-10-09')->points);

        $this->assertSame([10000, 9000, 9000, 11000, 11000], $balances);
    }

    public function test_another_users_money_never_shows(): void
    {
        $other = User::factory()->create();
        $theirs = Bookmaker::factory()->for($other)->create();
        $theirWallet = Bookmaker::factory()->for($other)->wallet()->create();
        BankrollTransaction::factory()->forBookmaker($theirs)->deposit(99900)->create(['occurred_on' => '2026-10-01']);
        BankrollTransfer::factory()->between($theirs, $theirWallet, 500)->create(['occurred_on' => '2026-10-02']);
        Bet::factory()->forBookmaker($theirs)->single()->partlyCashedOut(100, 50)->create(['placed_at' => '2026-10-03 12:00', 'stake' => 700]);

        $this->assertNull(app(BankrollQuery::class)->balanceHistory($this->user));

        BankrollTransaction::factory()->forBookmaker($this->account())->deposit(1000)->create(['occurred_on' => '2026-10-20']);

        $this->assertSame([1000, 1000], array_map(fn (BalancePoint $point): int => $point->balance, $this->history()->points));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_data(): void
    {
        $seed = function (): void {
            $account = $this->account();
            BankrollTransaction::factory()->forBookmaker($account)->deposit(1000)->create();
            BankrollTransfer::factory()->between($account, $this->account(), 100)->create();
            $this->bet($account)->partlyCashedOut(100, 50)->create(['stake' => 700]);
        };

        $seed();
        $few = $this->queriesForHistory();

        for ($i = 0; $i < 4; $i++) {
            $seed();
        }

        $this->assertSame(5, $few);
        $this->assertSame($few, $this->queriesForHistory());
    }

    private function queriesForHistory(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->history();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function history(?string $from = null, ?string $to = null): BalanceHistory
    {
        $history = app(BankrollQuery::class)->balanceHistory(
            $this->user,
            $from === null ? null : CarbonImmutable::parse($from),
            $to === null ? null : CarbonImmutable::parse($to),
        );
        $this->assertNotNull($history);

        return $history;
    }

    /**
     * A single at the odds, on one sport for all bets.
     */
    private function bet(Bookmaker $bookmaker, string $odds = '2.10'): BetFactory
    {
        return Bet::factory()->forBookmaker($bookmaker)->has(Selection::factory()->state(['position' => 1, 'odds' => $odds, 'sport_id' => $this->sport->id]), 'selections');
    }

    private function account(Currency $currency = Currency::Eur, string $exchangeRate = '1'): Bookmaker
    {
        return Bookmaker::factory()->for($this->user)->inCurrency($currency, $exchangeRate)->create();
    }
}
