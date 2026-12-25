<?php

namespace Tests\Feature\Bets;

use App\Domain\Bets\SettleBet;
use App\Domain\BetStatus;
use App\Domain\DateFormat;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Edit;
use App\Livewire\Bets\Index as BetsList;
use App\Livewire\Bets\Show;
use App\Livewire\Statistics\Index as Statistics;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The settlement date (6.18): optionally set when settling, and changed afterwards on the
 * edit form.
 */
class SettledAtTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-21 15:00:00');
        $this->user = User::factory()->create();
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
        $this->actingAs($this->user);
    }

    public function test_a_bet_settled_from_the_bet_page_can_get_an_earlier_date_in_the_users_zone_and_format(): void
    {
        $this->user->forceFill(['timezone' => 'Europe/Copenhagen', 'date_format' => DateFormat::MonthDayYear])->save();
        $bet = $this->bet();

        $this->page($bet)
            ->assertSee('Set an earlier settled date')
            ->call('editSettlementDate')
            ->set('settled_date', '10/20/2026')
            ->set('settled_time', '1830')
            ->call('setResult', $this->selectionId($bet), 'won')
            ->assertHasNoErrors()
            ->assertSet('editingSettledAt', false)
            ->assertSet('settled_date', '')
            ->assertSee('20 Oct 2026, 18:30')
            ->assertDontSee('Set an earlier settled date');

        $this->assertSettledAt('2026-10-20 16:30:00', $bet);
    }

    public function test_left_empty_the_bet_is_settled_now(): void
    {
        $bet = $this->bet();

        $this->page($bet)
            ->call('editSettlementDate')
            ->call('setResult', $this->selectionId($bet), 'lost')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-21 15:00:00', $bet);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function refusedDates(): array
    {
        return [
            'in the future' => ['21/10/2026', '15:01', 'settled_date', 'The settled time can’t be in the future.'],
            'before the bet was placed' => ['19/10/2026', '11:59', 'settled_date', 'The bet can’t be settled before it was placed.'],
            'a date without a time' => ['20/10/2026', '', 'settled_time', 'Enter the time too, or clear the date.'],
            'a time without a date' => ['', '18:00', 'settled_date', 'Enter the date too, or clear the time.'],
            'not a date' => ['31/02/2026', '18:00', 'settled_date', 'Enter a real date, like 21/10/2026.'],
            'not a time' => ['20/10/2026', '25:00', 'settled_time', 'Enter a 24-hour time, like 18:30.'],
        ];
    }

    #[DataProvider('refusedDates')]
    public function test_a_date_that_cannot_be_right_settles_nothing(string $date, string $time, string $field, string $message): void
    {
        $bet = $this->bet();
        $selection = $this->selectionId($bet);

        $pages = [
            $this->page($bet)->call('editSettlementDate')->set('settled_date', $date)->set('settled_time', $time)->call('setResult', $selection, 'won'),
            $this->page($bet)->call('editCashOut')->set('cashOutAmount', '50')->set('settled_date', $date)->set('settled_time', $time)->call('saveCashOut'),
            Livewire::test(BetsList::class)->call('editSettlementDate', $bet->id)->set('settled_date', $date)->set('settled_time', $time)->call('settle', $selection, 'won'),
        ];

        foreach ($pages as $page) {
            $page->assertHasErrors($field)->assertSee($message);
        }

        $bet->refresh();
        $this->assertSame(BetStatus::Open, $bet->status);
        $this->assertNull($bet->settled_at);
        $this->assertNull($bet->cash_out_amount);
        $this->assertNull($bet->selections()->sole()->result);
    }

    public function test_an_accumulator_keeps_the_date_until_it_is_settled(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['1.50', '2.00'])->create(['placed_at' => '2026-10-19 12:00:00']);
        [$first, $second] = $bet->selections->modelKeys();

        $page = $this->page($bet)
            ->call('editSettlementDate')
            ->set('settled_date', '20/10/2026')
            ->set('settled_time', '18:00')
            ->call('setResult', $first, 'won')
            ->assertSet('editingSettledAt', true)
            ->assertSet('settled_date', '20/10/2026');

        $this->assertNull($bet->refresh()->settled_at);

        $page->call('setResult', $second, 'won')->assertSet('editingSettledAt', false);

        $this->assertSettledAt('2026-10-20 18:00:00', $bet);
    }

    public function test_closing_the_fields_settles_the_bet_now(): void
    {
        $bet = $this->bet();

        $this->page($bet)
            ->call('editSettlementDate')
            ->set('settled_date', '20/10/2026')
            ->set('settled_time', '18:00')
            ->call('closeSettlementDate')
            ->call('setResult', $this->selectionId($bet), 'won');

        $this->assertSettledAt('2026-10-21 15:00:00', $bet);
    }

    public function test_a_date_typed_in_the_cash_out_form_is_not_used_by_the_result_buttons(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['1.50', '2.00'])->create(['placed_at' => '2026-10-19 12:00:00']);
        [$first, $second] = $bet->selections->modelKeys();

        $this->page($bet)
            ->call('editCashOut')
            ->set('settled_date', '20/10/2026')
            ->set('settled_time', '18:00')
            ->call('setResult', $first, 'won')
            ->call('setResult', $second, 'won');

        $this->assertSettledAt('2026-10-21 15:00:00', $bet);
    }

    public function test_the_edit_form_of_a_bet_settled_elsewhere_shows_its_date(): void
    {
        $bet = $this->bet();
        $form = Livewire::test(Edit::class, ['bet' => $bet]);

        app(SettleBet::class)->setResult($bet->selections()->sole(), SelectionResult::Won);

        $form->call('addSelection')
            ->assertSet('settled_date', '21/10/2026')
            ->assertSet('settled_time', '15:00');
    }

    public function test_a_cash_out_can_get_an_earlier_date_which_statistics_count_it_on(): void
    {
        $bet = $this->bet(startsAt: '2026-10-25 15:00:00');

        $this->page($bet)
            ->call('editCashOut')
            ->assertSee('Optional. Left empty, it is now.')
            ->set('cashOutAmount', '142.50')
            ->set('settled_date', '20/10/2026')
            ->set('settled_time', '18:00')
            ->call('saveCashOut')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-20 18:00:00', $bet);
        $this->assertSame('2026-10-20 18:00:00', $bet->refresh()->event_at->toDateTimeString());

        $this->page($bet)
            ->call('editCashOut')
            ->assertDontSee('Optional. Left empty, it is now.')
            ->set('cashOutAmount', '90')
            ->call('saveCashOut')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-20 18:00:00', $bet);
    }

    public function test_the_bets_list_can_settle_with_an_earlier_date(): void
    {
        $dated = $this->bet();
        $other = $this->bet();

        Livewire::test(BetsList::class)
            ->assertSee('Earlier date?')
            ->call('editSettlementDate', $dated->id)
            ->set('settled_date', '20/10/2026')
            ->set('settled_time', '18:00')
            // Another card's buttons don't take this card's date.
            ->call('settle', $this->selectionId($other), 'won')
            ->assertSet('datingBet', $dated->id)
            ->call('settle', $this->selectionId($dated), 'won')
            ->assertHasNoErrors()
            ->assertSet('datingBet', null)
            ->assertSet('settled_date', '');

        $this->assertSettledAt('2026-10-21 15:00:00', $other);
        $this->assertSettledAt('2026-10-20 18:00:00', $dated);
    }

    public function test_unsettling_clears_the_date_and_settling_again_is_now(): void
    {
        $bet = $this->bet();
        $settleBet = app(SettleBet::class);
        $selection = $bet->selections()->sole();
        $settleBet->setResult($selection, SelectionResult::Won, now()->subDay());

        $settleBet->setResult($selection, null);
        $this->assertNull($bet->refresh()->settled_at);

        $settleBet->setResult($selection, SelectionResult::Lost);
        $this->assertSettledAt('2026-10-21 15:00:00', $bet);
    }

    public function test_the_service_refuses_dates_that_cannot_be_right(): void
    {
        $settleBet = app(SettleBet::class);
        $open = $this->bet();
        $settled = $this->settledBet();

        foreach ([
            fn () => $settleBet->changeSettledAt($open, now()->subHour()),
            fn () => $settleBet->changeSettledAt($settled, now()->addMinute()),
            fn () => $settleBet->changeSettledAt($settled, $settled->placed_at->copy()->subDay()),
            fn () => $settleBet->cashOut($open, 1000, now()->addDay()),
        ] as $change) {
            try {
                $change();
                $this->fail('The date should be refused.');
            } catch (InvalidArgumentException) {
                $this->assertSame(BetStatus::Open, $open->fresh()?->status);
            }
        }

        $this->assertSettledAt('2026-10-20 12:00:00', $settled);
    }

    public function test_the_edit_form_shows_the_settled_fields_only_while_the_bet_is_settled(): void
    {
        Livewire::test(Edit::class, ['bet' => $this->bet()])
            ->assertDontSee('Settled')
            ->assertSet('settled_date', '');

        Livewire::test(Edit::class, ['bet' => $this->settledBet()])
            ->assertSee('Settled')
            ->assertSet('settled_date', '20/10/2026')
            ->assertSet('settled_time', '12:00');
    }

    public function test_the_bet_pages_settled_row_links_to_the_edit_form(): void
    {
        $bet = $this->settledBet();

        $this->page($bet)->assertSeeHtml('aria-label="Settled 20 Oct 2026, 12:00, change"');
    }

    public function test_the_date_is_changed_on_the_edit_form_and_keeps_a_manual_payout(): void
    {
        $bet = $this->settledBet();
        app(SettleBet::class)->overridePayout($bet, 20999);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('settled_date', '21/10/2026')
            ->set('settled_time', '09:15')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-21 09:15:00', $bet);
        $this->assertSame(20999, $bet->refresh()->payout);
        $this->assertTrue($bet->payout_is_manual);
    }

    public function test_saving_the_edit_form_without_changing_the_date_keeps_its_seconds(): void
    {
        $bet = $this->settledBet('2026-10-20 12:00:42');

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('notes', 'Checked')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-20 12:00:42', $bet);
    }

    public function test_the_edit_form_refuses_a_date_that_cannot_be_right(): void
    {
        $bet = $this->settledBet();

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('settled_date', '22/10/2026')
            ->call('save')
            ->assertHasErrors('settled_date')
            ->assertSee('The settled time can’t be in the future.')
            ->set('settled_date', '18/10/2026')
            ->assertSee('The bet can’t be settled before it was placed.')
            ->call('save')
            ->assertHasErrors('settled_date')
            ->set('settled_date', '')
            ->set('settled_time', '')
            ->call('save')
            ->assertHasErrors(['settled_date', 'settled_time']);

        $this->assertSettledAt('2026-10-20 12:00:00', $bet);
    }

    public function test_the_placed_time_cannot_be_moved_past_the_settled_time(): void
    {
        $bet = $this->settledBet();

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('placed_date', '21/10/2026')
            ->call('save')
            ->assertHasErrors('settled_date')
            ->set('settled_date', '21/10/2026')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-21 12:00:00', $bet);
    }

    public function test_an_imports_game_date_still_to_come_today_can_be_left_as_it_is(): void
    {
        $bet = $this->settledBet('2026-10-21 23:59:00');

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('notes', 'Checked')
            ->set('placed_time', '11:00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSettledAt('2026-10-21 23:59:00', $bet);
    }

    public function test_correcting_the_date_of_an_early_cash_out_moves_it_in_statistics(): void
    {
        $bet = $this->bet(startsAt: '2026-10-25 15:00:00');
        app(SettleBet::class)->cashOut($bet, 14250);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('settled_date', '20/10/2026')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-10-20 15:00:00', $bet->refresh()->event_at->toDateTimeString());
        $this->assertSame(14250, $bet->payout);
        Livewire::test(Statistics::class)
            ->call('useRange', 'custom')
            ->set('from', '2026-10-20')
            ->set('to', '2026-10-20')
            ->assertSee(['1 settled bet', '+€42.50']);
    }

    public function test_recently_settled_follows_a_changed_date(): void
    {
        $older = $this->settledBet('2026-10-20 10:00:00', 'Settled first');
        $this->settledBet('2026-10-20 11:00:00', 'Settled second');

        $this->assertListShows(['Settled second', 'Settled first']);

        app(SettleBet::class)->changeSettledAt($older, now()->subHour());

        $this->assertListShows(['Settled first', 'Settled second']);
    }

    public function test_another_user_can_neither_see_nor_change_the_date(): void
    {
        $open = $this->bet();
        $settled = $this->settledBet();
        $this->actingAs(User::factory()->create());

        $this->get(route('bets.edit', $settled))->assertNotFound();
        $this->get(route('bets.show', $settled))->assertNotFound();
        Livewire::test(Edit::class, ['bet' => $settled])->assertNotFound();

        Livewire::test(BetsList::class)->call('editSettlementDate', $open->id)->assertNotFound();

        $this->assertNull($open->refresh()->settled_at);

        $this->assertSettledAt('2026-10-20 12:00:00', $settled);
    }

    /**
     * An open single placed on 19 October at 12:00, of €100 at 2.10.
     */
    private function bet(?string $startsAt = null, string $event = 'Arsenal v Chelsea'): Bet
    {
        return Bet::factory()
            ->forBookmaker($this->bookmaker)
            ->has(Selection::factory()->state(['event_name' => $event, 'odds' => '2.10', 'event_starts_at' => $startsAt]), 'selections')
            ->create(['placed_at' => '2026-10-19 12:00:00', 'stake' => 10000, 'total_odds' => '2.10']);
    }

    private function settledBet(string $settledAt = '2026-10-20 12:00:00', string $event = 'Arsenal v Chelsea'): Bet
    {
        $bet = $this->bet(event: $event);
        app(SettleBet::class)->setResult($bet->selections()->sole(), SelectionResult::Won);
        $bet = $bet->refresh();
        $bet->forceFill(['settled_at' => $settledAt])->save();

        return $bet;
    }

    private function selectionId(Bet $bet): int
    {
        return $bet->selections()->sole()->id;
    }

    /**
     * @return Testable<Show>
     */
    private function page(Bet $bet): Testable
    {
        return Livewire::test(Show::class, ['bet' => $bet->fresh()]);
    }

    /**
     * @param  list<string>  $events
     */
    private function assertListShows(array $events): void
    {
        Livewire::test(BetsList::class)->set('status', 'settled')->assertSeeInOrder($events);
    }

    private function assertSettledAt(string $expected, Bet $bet): void
    {
        $this->assertSame($expected, $bet->refresh()->settled_at?->toDateTimeString());
    }
}
