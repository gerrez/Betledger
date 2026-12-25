<?php

namespace Tests\Feature\Bets;

use App\Domain\Bets\SettleBet;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Edit;
use App\Livewire\Bets\Index as BetsList;
use App\Livewire\Statistics\Index as Statistics;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A bet cashed out in full before its event counts on the day it was cashed out, not on
 * the event still to come, until the cash out is undone.
 */
class CashOutEventDateTest extends TestCase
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
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
        $this->settleBet = app(SettleBet::class);
        $this->actingAs($this->user);
    }

    public function test_a_bet_cashed_out_before_its_event_counts_in_a_range_ending_today(): void
    {
        $this->settleBet->cashOut($this->bet($this->bookmaker), 14250);

        Livewire::test(Statistics::class)
            ->call('useRange', 'custom')
            ->set('from', '2026-12-09')
            ->set('to', '2026-12-09')
            ->assertSee(['1 settled bet', '+€42.50']);
        Livewire::test(BetsList::class)
            ->set('status', 'settled')
            ->set('from', '2026-12-09')
            ->set('to', '2026-12-09')
            ->assertSee('Arsenal v Chelsea');
        Livewire::test(BetsList::class)
            ->set('status', 'settled')
            ->set('from', '2026-12-12')
            ->set('to', '2026-12-12')
            ->assertDontSee('Arsenal v Chelsea');
    }

    public function test_a_bet_cashed_out_during_its_event_counts_on_the_start(): void
    {
        $bet = $this->bet($this->bookmaker);
        $this->travelTo('2026-12-12 15:40:00');

        $this->settleBet->cashOut($bet, 14250);

        $this->assertEventAt('2026-12-12 15:00:00', $bet);
    }

    public function test_changing_the_cash_out_amount_keeps_the_date(): void
    {
        $bet = $this->bet($this->bookmaker);
        $this->settleBet->cashOut($bet, 14250);
        $this->travel(1)->day();

        $this->settleBet->cashOut($bet, 9000);

        $this->assertEventAt('2026-12-09 15:00:00', $bet);
    }

    public function test_undoing_the_cash_out_restores_the_event_date(): void
    {
        $bet = $this->bet($this->bookmaker);
        $this->settleBet->cashOut($bet, 14250);

        $this->settleBet->undoCashOut($bet);

        $this->assertFalse($bet->isSettled());
        $this->assertEventAt('2026-12-12 15:00:00', $bet);
    }

    public function test_undoing_the_cash_out_of_a_bet_with_results_and_clearing_them_keeps_the_event_date(): void
    {
        $bet = $this->bet($this->bookmaker);
        $this->settleBet->cashOut($bet, 14250);
        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Won);
        $this->assertEventAt('2026-12-09 15:00:00', $bet);

        $this->settleBet->undoCashOut($bet->refresh());
        $this->assertTrue($bet->isSettled());
        $this->assertEventAt('2026-12-12 15:00:00', $bet);

        $this->settleBet->clearResults($bet);
        $this->assertFalse($bet->isSettled());
        $this->assertEventAt('2026-12-12 15:00:00', $bet);
    }

    public function test_undoing_the_cash_out_of_an_imported_bet_restores_its_game_date(): void
    {
        $bet = $this->bet($this->bookmaker, startsAt: null, attributes: [
            'external_ref' => 'sportmarket:123',
            'imported_event_at' => '2026-12-09 23:59:00',
        ]);

        $this->settleBet->cashOut($bet, 14250);
        $this->assertEventAt('2026-12-09 15:00:00', $bet);

        $this->settleBet->undoCashOut($bet);
        $this->assertEventAt('2026-12-09 23:59:00', $bet);
    }

    public function test_editing_a_cashed_out_bet_keeps_the_rule(): void
    {
        $bet = $this->bet($this->bookmaker);
        $this->settleBet->cashOut($bet, 14250);

        // Still after the cash out.
        $this->edit($bet, ['selections.0.event_starts_date' => '2026-12-20']);
        $this->assertEventAt('2026-12-09 15:00:00', $bet);

        // Before the cash out: the event decides again.
        $this->edit($bet, ['selections.0.event_starts_date' => '2026-12-09', 'selections.0.event_starts_time' => '13:00']);
        $this->assertEventAt('2026-12-09 13:00:00', $bet);

        // Placed after the start: never before the placed date.
        $this->edit($bet, ['placed_date' => '2026-12-09', 'placed_time' => '14:00']);
        $this->assertEventAt('2026-12-09 14:00:00', $bet);
    }

    public function test_a_partial_cash_out_leaves_the_event_date_alone(): void
    {
        $bet = $this->bet($this->bookmaker);

        $this->settleBet->partialCashOut($bet, 7000, 5000);
        $this->assertEventAt('2026-12-12 15:00:00', $bet);

        $this->settleBet->setResult($bet->selections()->sole(), SelectionResult::Won);
        $this->assertEventAt('2026-12-12 15:00:00', $bet);
    }

    public function test_another_users_cash_out_never_counts(): void
    {
        $theirBet = $this->bet(Bookmaker::factory()->create());
        $this->settleBet->cashOut($theirBet, 14250);
        $ownBet = $this->bet($this->bookmaker);

        Livewire::test(Statistics::class)
            ->call('useRange', 'custom')
            ->set('from', '2026-12-09')
            ->set('to', '2026-12-09')
            ->assertDontSee(['1 settled bet', '42.50']);
        Livewire::test(BetsList::class)
            ->set('status', 'settled')
            ->set('from', '2026-12-09')
            ->set('to', '2026-12-09')
            ->assertDontSee('Arsenal v Chelsea');
        $this->assertEventAt('2026-12-12 15:00:00', $ownBet);
    }

    /**
     * An open 100.00 single placed yesterday, on a match on 12 December by default.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function bet(Bookmaker $bookmaker, ?string $startsAt = '2026-12-12 15:00:00', array $attributes = []): Bet
    {
        $bet = Bet::factory()->forBookmaker($bookmaker)->single('2.10')->create(['stake' => 10000, 'placed_at' => '2026-12-08 12:00:00', ...$attributes]);
        $bet->selections()->update(['event_name' => 'Arsenal v Chelsea', 'event_starts_at' => $startsAt]);
        $bet->syncEventAt()->save();

        return $bet;
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function edit(Bet $bet, array $fields): void
    {
        Livewire::test(Edit::class, ['bet' => $bet->refresh()])
            ->set($fields)
            ->call('save')
            ->assertHasNoErrors();
    }

    private function assertEventAt(string $expected, Bet $bet): void
    {
        $this->assertSame($expected, $bet->refresh()->event_at->toDateTimeString());
    }
}
