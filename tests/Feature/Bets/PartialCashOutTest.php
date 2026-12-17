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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Constraints\SeeInOrder;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cashing out part of an open bet (4.4b): the rest of the stake stays on and settles by
 * the results; each partial cash out is recorded and the last one can be undone.
 */
class PartialCashOutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    private SettleBet $settleBet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 15:00:00');
        $this->user = User::factory()->create();
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create(['name' => 'Unibet']);
        $this->settleBet = app(SettleBet::class);
    }

    public function test_a_partial_cash_out_is_recorded_and_the_bet_stays_open(): void
    {
        $bet = $this->single();

        $this->settleBet->partialCashOut($bet, 4000, 5000);

        $bet->refresh();
        $this->assertSame(BetStatus::Open, $bet->status);
        $this->assertNull($bet->payout);
        $part = $bet->partialCashOuts()->sole();
        $this->assertSame([4000, 5000, $this->user->id], [$part->amount, $part->stake, $part->user_id]);
        $this->assertTrue($part->cashed_out_at->equalTo(now()));
    }

    public function test_the_rest_settles_by_the_result_with_the_amounts_taken(): void
    {
        $bet = $this->single();
        $this->settleBet->partialCashOut($bet, 4000, 5000);
        $this->travel(1)->hours();
        $this->settleBet->partialCashOut($bet, 1500, 3000);

        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Won);

        // 40.00 + 15.00 taken, and the 30.00 still on wins at 2.10: 55.00 + 63.00.
        $bet->refresh();
        $this->assertSame(BetStatus::Settled, $bet->status);
        $this->assertSame(11800, $bet->payout);
        $this->assertSame(1800, $bet->profit);

        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Lost);
        $this->assertSame(-4500, $bet->refresh()->profit);
    }

    public function test_undo_reverses_the_last_partial_cash_out(): void
    {
        $bet = $this->single();
        $this->settleBet->partialCashOut($bet, 4000, 5000);
        $this->travel(1)->hours();
        $this->settleBet->partialCashOut($bet, 1500, 3000);
        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Won);

        $this->settleBet->undoPartialCashOut($bet);

        // 40.00 taken, and the 50.00 still on wins at 2.10: 40.00 + 105.00.
        $this->assertSame([4000], $bet->partialCashOuts()->pluck('amount')->all());
        $this->assertSame(14500, $bet->refresh()->payout);

        $this->settleBet->undoPartialCashOut($bet);
        $this->assertSame(21000, $bet->refresh()->payout);
        $this->assertSame(0, $bet->partialCashOuts()->count());
    }

    public function test_cashing_out_the_rest_adds_the_amounts_taken(): void
    {
        $bet = $this->single();
        $this->settleBet->partialCashOut($bet, 4000, 5000);

        $this->settleBet->cashOut($bet, 5500);

        $bet->refresh();
        $this->assertSame(9500, $bet->payout);
        $this->assertSame(-500, $bet->profit);

        $this->expectException(InvalidArgumentException::class);
        $this->settleBet->undoPartialCashOut($bet);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidRemainingStakes(): array
    {
        return [
            'nothing left on' => [0],
            'the whole stake still on' => [10000],
            'more than the stake' => [12000],
        ];
    }

    #[DataProvider('invalidRemainingStakes')]
    public function test_a_partial_cash_out_must_leave_less_stake_on_but_some(int $remainingStake): void
    {
        $bet = $this->single();

        $this->expectException(InvalidArgumentException::class);

        $this->settleBet->partialCashOut($bet, 4000, $remainingStake);
    }

    public function test_a_settled_bet_cannot_be_partly_cashed_out(): void
    {
        $bet = $this->single(SelectionResult::Won);

        $this->expectException(InvalidArgumentException::class);

        $this->settleBet->partialCashOut($bet, 4000, 5000);
    }

    public function test_part_of_a_bet_can_be_cashed_out_and_undone_on_its_page(): void
    {
        $bet = $this->single();

        $page = $this->page($bet)
            ->call('editPartialCashOut')
            ->set('partialAmount', '40')
            ->set('remainingStake', '50,00')
            ->call('savePartialCashOut')
            ->assertHasNoErrors()
            ->assertSet('editingPartialCashOut', false);

        $this->assertSeeInOrder($page, [
            'Open',
            '€145.00',
            'Partly cashed out',
            '16 Dec 2026, 15:00',
            '€40.00 for €50.00 of the stake',
            '€50.00 of the stake is still on.',
            'Undo last partial cash out',
            'Cash out the rest',
            'Cash out part',
            '€100.00 · €50.00 still on',
        ]);
        $this->assertSame(1, $bet->partialCashOuts()->count());

        $page->assertSeeHtml('data-confirm-title="Undo the last partial cash out?"')
            ->call('undoPartialCashOut')
            ->assertDontSee('Partly cashed out');

        $this->assertSame(0, $bet->partialCashOuts()->count());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'no amount' => ['', '50', 'partialAmount'],
            'a negative amount' => ['-5', '50', 'partialAmount'],
            'no stake left on' => ['40', '', 'remainingStake'],
            'the whole stake left on' => ['40', '100', 'remainingStake'],
            'nothing left on' => ['40', '0', 'remainingStake'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_refused(string $amount, string $remainingStake, string $field): void
    {
        $bet = $this->single();

        $this->page($bet)
            ->call('editPartialCashOut')
            ->set('partialAmount', $amount)
            ->set('remainingStake', $remainingStake)
            ->call('savePartialCashOut')
            ->assertHasErrors($field);

        $this->assertSame(0, $bet->partialCashOuts()->count());
    }

    public function test_the_full_cash_out_of_the_rest_shows_what_it_paid_in_all(): void
    {
        $bet = $this->single();
        $this->settleBet->partialCashOut($bet, 4000, 5000);
        $this->settleBet->cashOut($bet, 5500);

        $this->page($bet)
            ->assertSee(['Cashed out the rest for €55.00, a payout of €95.00 in all.', '€50.00 of the stake was still on until the cash out.'])
            ->assertDontSee(['Undo last partial cash out', 'Cash out part']);
    }

    public function test_a_bet_its_results_settled_shows_the_stake_that_stayed_on(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('2.10')->partlyCashedOut(5000, 4000)->settled(SelectionResult::Won)->create(['stake' => 10000]);

        $this->page($bet)
            ->assertSee(['Payout €145.00', '€50.00 of the stake stayed on and was settled by the results.', 'Undo last partial cash out'])
            ->assertDontSee('is still on');
    }

    public function test_the_edit_form_keeps_the_stake_above_what_was_cashed_out(): void
    {
        $bet = $this->single();
        $this->settleBet->partialCashOut($bet, 4000, 5000);
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->assertSee('€145.00')
            ->set('stake', '50')
            ->call('save')
            ->assertHasErrors(['stake' => 'The stake must be above the 50.00 already cashed out.'])
            ->set('stake', '120')
            ->call('save')
            ->assertHasNoErrors();

        // 70.00 still on: 40.00 + 70.00 × 2.10 if it wins.
        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Won);
        $this->assertSame(4000 + 14700, $bet->refresh()->payout);
    }

    public function test_statistics_count_the_stake_still_on_while_open_and_the_whole_bet_once_settled(): void
    {
        $open = $this->single();
        $this->settleBet->partialCashOut($open, 4000, 5000);
        $settled = $this->single();
        $this->settleBet->partialCashOut($settled, 4000, 5000);
        $this->settleBet->setResult($settled->selections()->sole(), SelectionResult::Lost);

        $totals = app(StatisticsCalculator::class)->totals(app(StatisticsQuery::class)->bets($this->user, new StatisticsFilter));

        $this->assertSame(1, $totals->openBets);
        $this->assertSame(5000, $totals->openStake);
        $this->assertSame(1, $totals->settledBets);
        $this->assertSame(10000, $totals->turnover);
        $this->assertSame(-6000, $totals->profit);
        $this->assertSame(1, $totals->losingBets);

        $openStake = app(StatisticsQuery::class)->openStake($this->user);
        $this->assertSame([1, 5000], [$openStake->bets, $openStake->stake]);
    }

    public function test_a_free_bet_counts_the_amount_taken_as_profit_once_settled(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('3.00')->freeBet()->partlyCashedOut(5000, 3000)->settled(SelectionResult::Lost)->create(['stake' => 10000]);

        $this->assertSame(3000, $bet->refresh()->profit);

        $totals = app(StatisticsCalculator::class)->totals(app(StatisticsQuery::class)->bets($this->user, new StatisticsFilter));
        $this->assertSame(1, $totals->winningBets);
        $this->assertSame(0, $totals->turnover);
    }

    public function test_the_bankroll_counts_the_stake_still_on_and_the_amounts_taken(): void
    {
        BankrollTransaction::factory()->forBookmaker($this->bookmaker)->deposit(50000)->create();
        $bet = $this->single();
        $this->settleBet->partialCashOut($bet, 4000, 5000);

        $row = app(BankrollQuery::class)->bankroll($this->user)->rows[0]->figures;

        // 500.00 − the 100.00 staked + the 40.00 taken.
        $this->assertSame(5000, $row->openStake);
        $this->assertSame(0, $row->profit);
        $this->assertSame(44000, $row->balance);

        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Won);
        $row = app(BankrollQuery::class)->bankroll($this->user)->rows[0]->figures;

        $this->assertSame(0, $row->openStake);
        $this->assertSame(4500, $row->profit);
        $this->assertSame(54500, $row->balance);
    }

    public function test_users_cannot_cash_out_part_of_another_users_bet(): void
    {
        $theirBet = Bet::factory()->single('2.10')->partlyCashedOut(2500, 2000)->create(['stake' => 10000]);
        $this->actingAs($this->user);

        Livewire::test(Show::class, ['bet' => $theirBet])->assertForbidden();

        $this->assertSame(1, $theirBet->partialCashOuts()->count());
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
}
