<?php

namespace Tests\Feature\Bets;

use App\Domain\Bets\RecordBet;
use App\Domain\Bets\SettleBet;
use App\Domain\BetStatus;
use App\Livewire\Bets\Show;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Constraints\SeeInOrder;
use InvalidArgumentException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Closing odds added, changed and removed per selection on the bet detail page (6.9).
 */
class QuickClosingOddsTest extends TestCase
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
    }

    public function test_closing_odds_can_be_added_changed_and_removed_with_clv_shown_at_once(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();
        $selection = $bet->selections()->firstOrFail();

        $page = $this->page($bet)
            ->assertSee('Add closing odds')
            ->call('editClosingOdds', $selection->id)
            ->assertSet('editingClosingOddsFor', $selection->id)
            ->assertSet('closingOdds', '')
            ->set('closingOdds', ' 1,88 ')
            ->call('saveClosingOdds')
            ->assertHasNoErrors()
            ->assertSet('editingClosingOddsFor', null)
            ->assertSee(['Closing odds 1.88', 'Beat the close +3.7%'])
            ->assertSee('Change closing odds')
            ->assertDontSee('Add closing odds');

        $this->assertSame('1.880', $selection->refresh()->closing_odds);

        $page->call('editClosingOdds', $selection->id)
            ->assertSet('closingOdds', '1.88')
            ->set('closingOdds', '2.10')
            ->call('saveClosingOdds')
            ->assertSee(['Closing odds 2.10', 'Missed the close −7.1%']);

        $this->assertSame('2.100', $selection->refresh()->closing_odds);

        $page->call('editClosingOdds', $selection->id)
            ->assertSee('Remove closing odds')
            ->call('clearClosingOdds')
            ->assertSet('editingClosingOddsFor', null)
            ->assertSee('Add closing odds')
            ->assertDontSee('Closing odds 2.10');

        $this->assertNull($selection->refresh()->closing_odds);
    }

    public function test_saving_an_empty_field_removes_the_closing_odds(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();
        $selection = $bet->selections()->firstOrFail();
        $selection->update(['closing_odds' => '1.880']);

        $this->page($bet)
            ->call('editClosingOdds', $selection->id)
            ->set('closingOdds', '  ')
            ->call('saveClosingOdds')
            ->assertHasNoErrors()
            ->assertSee('Add closing odds');

        $this->assertNull($selection->refresh()->closing_odds);
    }

    public function test_an_accumulator_shows_its_clv_once_every_selection_has_closing_odds(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->accumulator(['2.00', '1.50'])->create();
        [$first, $second] = $bet->selections()->orderBy('position')->get()->all();
        $first->update(['closing_odds' => '1.80']);

        $page = $this->page($bet)->assertDontSeeHtml('>CLV</dt>');

        $page->call('editClosingOdds', $second->id)->set('closingOdds', '1.50')->call('saveClosingOdds');

        $this->assertThat(['CLV', '+11.1%'], new SeeInOrder($page->html()));
        $this->assertSame('2.000', $first->refresh()->odds);
        $this->assertSame('1.500', $second->refresh()->closing_odds);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidClosingOdds(): array
    {
        return [
            'exactly 1' => ['1', 'Odds must be above 1, like 1.95.'],
            'below 1' => ['0.95', 'Odds must be above 1, like 1.95.'],
            'four decimals' => ['1.8805', 'Odds can have at most 3 decimals, like 1.95.'],
            'eight digits' => ['12345678', 'Odds can’t be above 9,999,999.999.'],
            'not a number' => ['abc', 'Enter the odds as a number, like 1.95.'],
            'two decimal commas' => ['1,8,8', 'Enter the odds as a number, like 1.95.'],
        ];
    }

    #[DataProvider('invalidClosingOdds')]
    public function test_invalid_closing_odds_are_refused(string $closingOdds, string $message): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();
        $selection = $bet->selections()->firstOrFail();
        $selection->update(['closing_odds' => '1.880']);

        $this->page($bet)
            ->call('editClosingOdds', $selection->id)
            ->set('closingOdds', $closingOdds)
            ->call('saveClosingOdds')
            ->assertHasErrors('closingOdds')
            ->assertSee($message)
            ->assertSet('editingClosingOddsFor', $selection->id);

        $this->assertSame('1.880', $selection->refresh()->closing_odds);
    }

    public function test_closing_odds_never_change_results_or_a_payout_entered_by_hand(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->settled()->create(['stake' => 10000]);
        app(SettleBet::class)->overridePayout($bet, 18000);
        $before = $bet->refresh()->only(['status', 'payout', 'profit', 'payout_is_manual', 'settled_at', 'event_at', 'total_odds']);
        $selection = $bet->selections()->firstOrFail();

        $this->page($bet)
            ->call('editClosingOdds', $selection->id)
            ->set('closingOdds', '1.80')
            ->call('saveClosingOdds')
            ->assertSee(['Payout €180.00', 'entered manually', 'Beat the close +8.3%']);

        $this->assertEquals($before, $bet->refresh()->only(array_keys($before)));
        $this->assertSame(BetStatus::Settled, $bet->status);
        $this->assertSame('won', $selection->refresh()->result?->value);
    }

    public function test_record_bet_sets_only_the_closing_odds_and_refuses_odds_it_cannot_store(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();
        $selection = $bet->selections()->firstOrFail();
        $recordBet = app(RecordBet::class);

        $recordBet->setClosingOdds($selection, '1.9');
        $this->assertSame('1.900', $selection->refresh()->closing_odds);
        $this->assertSame('1.950', $selection->odds);

        $recordBet->setClosingOdds($selection, null);
        $this->assertNull($selection->refresh()->closing_odds);

        $this->expectException(InvalidArgumentException::class);
        $recordBet->setClosingOdds($selection, '1');
    }

    public function test_users_cannot_open_or_edit_closing_odds_of_another_users_selection(): void
    {
        $theirBet = Bet::factory()->single('2.10')->create();
        $theirSelection = $theirBet->selections()->firstOrFail();
        $theirSelection->update(['closing_odds' => '2.000']);
        $myBet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();

        $this->actingAs($this->user);
        Livewire::test(Show::class, ['bet' => $theirBet])->assertNotFound();

        $this->page($myBet)->call('editClosingOdds', $theirSelection->id)->assertNotFound();

        $this->assertSame('2.000', $theirSelection->refresh()->closing_odds);
    }

    public function test_the_open_form_cannot_be_pointed_at_another_selection_from_the_browser(): void
    {
        $theirSelection = Bet::factory()->single('2.10')->create()->selections()->firstOrFail();
        $myBet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->page($myBet)->set('editingClosingOddsFor', $theirSelection->id);
    }

    public function test_a_selection_of_another_of_the_users_own_bets_is_not_found_on_this_page(): void
    {
        $otherSelection = Bet::factory()->forBookmaker($this->bookmaker)->single('2.10')->create()->selections()->firstOrFail();
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single('1.95')->create();

        $this->page($bet)->call('editClosingOdds', $otherSelection->id)->assertNotFound();

        $this->assertInstanceOf(Selection::class, $otherSelection->refresh());
        $this->assertNull($otherSelection->closing_odds);
    }

    private function page(Bet $bet): Testable
    {
        $this->actingAs($this->user);

        return Livewire::test(Show::class, ['bet' => $bet]);
    }
}
