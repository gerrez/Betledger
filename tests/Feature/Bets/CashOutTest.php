<?php

namespace Tests\Feature\Bets;

use App\Domain\Bankroll\BankrollQuery;
use App\Domain\Bets\SettleBet;
use App\Domain\BetStatus;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Statistics\StatisticsCalculator;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\StatisticsQuery;
use App\Livewire\Bets\Edit;
use App\Livewire\Bets\Show;
use App\Models\BankrollTransaction;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Constraints\SeeInOrder;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cashing out an open bet (4.4): it is settled with the amount the bookmaker paid,
 * whatever its selections' results, until the cash out is undone.
 */
class CashOutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    private SettleBet $settleBet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 15:00:00');
        $this->user = User::factory()->create();
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create(['name' => 'Unibet']);
        $this->settleBet = app(SettleBet::class);
    }

    public function test_cashing_out_settles_an_open_bet_now_with_the_amount_paid(): void
    {
        $bet = $this->single();

        $this->settleBet->cashOut($bet, 14250);

        $bet->refresh();
        $this->assertSame(BetStatus::Settled, $bet->status);
        $this->assertSame(14250, $bet->cash_out_amount);
        $this->assertSame(14250, $bet->payout);
        $this->assertSame(4250, $bet->profit);
        $this->assertFalse($bet->payout_is_manual);
        $this->assertTrue($bet->settled_at?->equalTo(now()));
        $this->assertNull($bet->selections()->sole()->result);
    }

    public function test_a_cashed_out_free_bet_makes_the_amount_paid(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('3.00')->freeBet()->create(['stake' => 10000]);

        $this->settleBet->cashOut($bet, 6000);

        $this->assertSame(6000, $bet->refresh()->profit);
    }

    public function test_results_set_after_a_cash_out_dont_change_what_it_paid(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['1.50', '2.00'])->withResults(SelectionResult::Won, null)->create(['stake' => 10000]);
        $this->settleBet->cashOut($bet, 21050);
        $settledAt = $bet->settled_at;
        $this->travel(2)->hours();

        $this->settleBet->setResult($this->selection($bet, 2), SelectionResult::Lost);
        $this->assertCashedOut($bet, 21050, 11050, $settledAt);

        $this->settleBet->clearResults($bet);
        $this->assertCashedOut($bet, 21050, 11050, $settledAt);
    }

    public function test_the_amount_can_be_changed_and_keeps_the_settlement_date(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);
        $settledAt = $bet->settled_at;
        $this->travel(1)->day();

        $this->settleBet->cashOut($bet, 9000);

        $this->assertCashedOut($bet, 9000, -1000, $settledAt);
    }

    public function test_undoing_a_cash_out_settles_the_bet_by_its_results_again(): void
    {
        $open = $this->single();
        $this->settleBet->cashOut($open, 14250);

        $this->settleBet->undoCashOut($open);

        $open->refresh();
        $this->assertNull($open->cash_out_amount);
        $this->assertSame(BetStatus::Open, $open->status);
        $this->assertNull($open->payout);
        $this->assertNull($open->profit);
        $this->assertNull($open->settled_at);

        $decided = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['1.50', '2.00'])->withResults(SelectionResult::Won, null)->create(['stake' => 10000]);
        $this->settleBet->cashOut($decided, 21050);
        $this->settleBet->setResult($this->selection($decided, 2), SelectionResult::Won);

        $this->settleBet->undoCashOut($decided);

        $decided->refresh();
        $this->assertNull($decided->cash_out_amount);
        $this->assertSame(BetStatus::Settled, $decided->status);
        $this->assertSame(30000, $decided->payout);
        $this->assertSame(20000, $decided->profit);
    }

    public function test_a_bet_settled_by_its_results_cannot_be_cashed_out(): void
    {
        $bet = $this->single(result: SelectionResult::Won);

        $this->expectException(InvalidArgumentException::class);

        $this->settleBet->cashOut($bet, 14250);
    }

    public function test_a_cash_out_cannot_be_negative(): void
    {
        $bet = $this->single();

        $this->expectException(InvalidArgumentException::class);

        $this->settleBet->cashOut($bet, -1);
    }

    public function test_a_cashed_out_bet_has_no_manual_payout(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);

        $this->expectException(InvalidArgumentException::class);

        $this->settleBet->overridePayout($bet, 15000);
    }

    public function test_an_open_bet_can_be_cashed_out_on_its_page(): void
    {
        $bet = $this->single();

        $page = $this->page($bet)
            ->assertSee('Cash out')
            ->call('editCashOut')
            ->assertSet('cashOutAmount', '')
            ->assertSee('What the bookmaker paid you.')
            ->set('cashOutAmount', '142,50')
            ->call('saveCashOut')
            ->assertHasNoErrors()
            ->assertSet('editingCashOut', false)
            ->assertDontSee('Bookmaker paid a different amount?');

        $this->assertSeeInOrder($page, ['Cashed out', '+€42.50', 'Payout €142.50', 'cashed out', 'Cashed out for €142.50.', 'Change amount', 'Undo cash out']);
        $this->assertCashedOut($bet, 14250, 4250, now());
    }

    public function test_the_amount_can_be_changed_and_the_cash_out_undone_on_the_page(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);

        $page = $this->page($bet)
            ->call('editCashOut')
            ->assertSet('cashOutAmount', '142.50')
            ->assertSee('Save amount')
            ->set('cashOutAmount', '90')
            ->call('saveCashOut')
            ->assertHasNoErrors()
            ->assertSee(['Payout €90.00', 'cashed out']);

        $this->assertSame(-1000, $bet->refresh()->profit);

        $page->assertSeeHtml('data-confirm-title="Undo the cash out?"')
            ->call('undoCashOut')
            ->assertSee(['Open', 'Cash out'])
            ->assertDontSee('Undo cash out');

        $this->assertSame(BetStatus::Open, $bet->refresh()->status);
        $this->assertNull($bet->cash_out_amount);
    }

    public function test_a_result_can_still_be_set_on_a_cashed_out_bet(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);

        $page = $this->page($bet)->call('setResult', $bet->selections()->firstOrFail()->id, 'lost');

        $this->assertSeeInOrder($page, ['Cashed out', '+€42.50', 'Clear result', 'Undo cash out']);
        $page->assertDontSee('Clear result (back to open)');
        $this->assertSame(SelectionResult::Lost, $bet->selections()->sole()->result);
        $this->assertCashedOut($bet, 14250, 4250, now());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'empty' => [''],
            'negative' => ['-5'],
            'three decimals' => ['142.505'],
            'thousands separator' => ['1,000.00'],
            'too large' => ['1000000000000'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_an_invalid_cash_out_amount_is_refused(string $amount): void
    {
        $bet = $this->single();

        $this->page($bet)->call('editCashOut')->set('cashOutAmount', $amount)->call('saveCashOut')->assertHasErrors('cashOutAmount');

        $bet->refresh();
        $this->assertSame(BetStatus::Open, $bet->status);
        $this->assertNull($bet->cash_out_amount);
    }

    public function test_a_bet_settled_by_its_results_offers_no_cash_out(): void
    {
        $bet = $this->single(result: SelectionResult::Won);

        $this->page($bet)
            ->assertDontSee('Cash out')
            ->assertSee('Bookmaker paid a different amount?')
            ->call('editCashOut')
            ->assertSet('editingCashOut', false)
            ->set('cashOutAmount', '50')
            ->call('saveCashOut');

        $bet->refresh();
        $this->assertNull($bet->cash_out_amount);
        $this->assertSame(21000, $bet->payout);
    }

    public function test_a_cashed_out_bet_offers_no_manual_payout(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);

        $this->page($bet)
            ->call('editPayout')
            ->assertSet('editingPayout', false)
            ->set('payout', '200')
            ->call('savePayout');

        $bet->refresh();
        $this->assertSame(14250, $bet->payout);
        $this->assertFalse($bet->payout_is_manual);
    }

    public function test_editing_the_stake_of_a_cashed_out_bet_keeps_the_cash_out(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->assertSee(['Cashed out · payout €142.50 · profit +€42.50', "Results don't change the payout of a cashed-out bet."], escape: false)
            ->set('stake', '150')
            ->assertSee(['Payout (cashed out)', '€142.50', '−€7.50'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertCashedOut($bet, 14250, -750, now());
    }

    public function test_the_bets_list_shows_a_cashed_out_bet_as_cashed_out(): void
    {
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);

        $this->actingAs($this->user)->get(route('bets.index', ['status' => 'settled']))
            ->assertOk()
            ->assertSee(['Cashed out', '+€42.50'])
            ->assertDontSee('Settled: ');
    }

    public function test_statistics_count_a_cashed_out_bet_by_its_profit(): void
    {
        $win = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['1.50', '2.00'])->withResults(SelectionResult::Won, null)->create(['stake' => 10000]);
        $this->settleBet->cashOut($win, 21050);
        $loss = $this->single();
        $this->settleBet->cashOut($loss, 4000);
        $freeForNothing = Bet::factory()->forBookmaker($this->bookmaker)->single('3.00')->freeBet()->create(['stake' => 10000]);
        $this->settleBet->cashOut($freeForNothing, 0);

        $totals = app(StatisticsCalculator::class)->totals(app(StatisticsQuery::class)->bets($this->user, new StatisticsFilter));

        $this->assertSame(3, $totals->settledBets);
        $this->assertSame(0, $totals->openBets);
        $this->assertSame(0, $totals->openStake);
        $this->assertSame(20000, $totals->turnover);
        $this->assertSame(11050 - 6000, $totals->profit);
        $this->assertSame(1, $totals->winningBets);
        // A free bet cashed out for nothing is neither a win nor a loss, like a void one.
        $this->assertSame(1, $totals->losingBets);
    }

    public function test_the_bankroll_counts_a_cash_out_as_settled_profit(): void
    {
        BankrollTransaction::factory()->forBookmaker($this->bookmaker)->deposit(50000)->create();
        $bet = $this->single();
        $this->settleBet->cashOut($bet, 14250);

        $row = app(BankrollQuery::class)->bankroll($this->user)->rows[0]->figures;

        $this->assertSame(0, $row->openStake);
        $this->assertSame(4250, $row->profit);
        $this->assertSame(54250, $row->balance);
    }

    public function test_users_cannot_cash_out_another_users_bet(): void
    {
        $theirBet = Bet::factory()->single('2.10')->create();
        $this->actingAs($this->user);

        Livewire::test(Show::class, ['bet' => $theirBet])->assertForbidden();

        $this->assertNull($theirBet->refresh()->cash_out_amount);
        $this->assertSame(BetStatus::Open, $theirBet->status);
    }

    private function assertCashedOut(Bet $bet, int $amount, int $profit, mixed $settledAt): void
    {
        $bet->refresh();
        $this->assertSame(BetStatus::Settled, $bet->status);
        $this->assertSame($amount, $bet->cash_out_amount);
        $this->assertSame($amount, $bet->payout);
        $this->assertSame($profit, $bet->profit);
        $this->assertTrue($bet->settled_at?->equalTo($settledAt));
    }

    /**
     * Livewire forwards assertSeeInOrder() after a call to the raw JSON response, so this
     * checks the rendered HTML instead.
     *
     * @param  list<string>  $values
     */
    private function assertSeeInOrder(Testable $page, array $values): void
    {
        $this->assertThat(array_map(e(...), $values), new SeeInOrder($page->html()));
    }

    private function page(Bet $bet): Testable
    {
        $this->actingAs($this->user);

        return Livewire::test(Show::class, ['bet' => $bet]);
    }

    private function single(?SelectionResult $result = null): Bet
    {
        $factory = Bet::factory()->forBookmaker($this->bookmaker)->single('2.10');

        return ($result === null ? $factory : $factory->settled($result))->create(['stake' => 10000]);
    }

    private function selection(Bet $bet, int $position): Selection
    {
        return $bet->selections()->where('position', $position)->sole();
    }
}
