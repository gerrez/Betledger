<?php

namespace Tests\Feature\Bets;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Statistics\BetFigures;
use App\Domain\Statistics\StatisticsQuery;
use App\Livewire\Bets\Index;
use App\Livewire\Statistics\Index as Statistics;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class BetsListTotalsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $unibet;

    private Bet $otherUsersBet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-21 15:00:00');

        $this->user = User::factory()->create();
        $this->unibet = Bookmaker::factory()->for($this->user)->create(['name' => 'Unibet']);
        $kroner = Bookmaker::factory()->for($this->user)->inCurrency(Currency::Dkk, '0.1341')->create();

        $this->bet($this->unibet, 'Arsenal v Chelsea', '2.00', 10000, SelectionResult::Won);
        $this->bet($this->unibet, 'Liverpool v Everton', '2.10', 5000, SelectionResult::Lost);
        $this->bet($this->unibet, 'Liverpool v Spurs', '3.00', 2000, SelectionResult::Won, freeBet: true);
        $this->bet($this->unibet, 'Liverpool v Leeds', '1.80', 3000, null);
        // 100.00 kr at 0.1341 = €13.41.
        $this->bet($kroner, 'Liverpool v City', '2.00', 10000, SelectionResult::Won);

        $otherUser = User::factory()->create();
        $this->otherUsersBet = $this->bet(Bookmaker::factory()->for($otherUser)->create(), 'Liverpool v Brighton', '2.00', 100000, SelectionResult::Won);
    }

    public function test_the_settled_tab_totals_the_settled_bets_in_the_base_currency(): void
    {
        // Turnover leaves the free bet's stake out; profit counts its €40.00.
        $this->list(['status' => 'settled'])
            ->assertSeeInOrder(['4 bets', '· turnover', '€163.41', '· profit', '+€103.41', '· ROI', '+63.3%']);
    }

    public function test_the_totals_follow_the_search_and_filters(): void
    {
        $this->list(['status' => 'settled', 'search' => 'liverpool'])
            ->assertSeeInOrder(['3 bets', '· turnover', '€63.41', '· profit', '+€3.41', '· ROI', '+5.4%']);
    }

    public function test_the_all_tab_says_how_many_of_the_bets_are_settled(): void
    {
        $this->list(['status' => 'all', 'bookmaker' => (string) $this->unibet->id])
            ->assertSeeInOrder(['4 bets, 3 settled', '· turnover', '€150.00', '· profit', '+€90.00', '· ROI', '+60.0%']);

        $this->list(['status' => 'all', 'search' => 'leeds'])
            ->assertSee('1 bet')
            ->assertDontSee('turnover');
    }

    public function test_the_open_tab_has_no_totals(): void
    {
        $this->list(['search' => 'liverpool'])
            ->assertSee('1 bet')
            ->assertDontSee('turnover');
    }

    public function test_the_totals_are_the_ones_statistics_shows_for_the_same_filters(): void
    {
        $this->list(['status' => 'settled', 'bookmaker' => (string) $this->unibet->id])
            ->assertSeeInOrder(['3 bets', '· turnover', '€150.00', '· profit', '+€90.00', '· ROI', '+60.0%']);

        Livewire::actingAs($this->user)
            ->withQueryParams(['range' => 'all', 'bookmaker' => (string) $this->unibet->id])
            ->test(Statistics::class)
            ->assertSeeInOrder(['Profit', '+€90.00', 'Turnover', '€150.00', 'ROI', '+60.0%']);
    }

    public function test_another_users_bets_never_count(): void
    {
        $this->list(['status' => 'all'])
            ->assertSeeInOrder(['5 bets, 4 settled', '· turnover', '€163.41'])
            ->assertDontSee('Liverpool v Brighton');

        $this->list(['status' => 'settled', 'bookmaker' => (string) $this->otherUsersBet->bookmaker_id])
            ->assertSee('No settled bets match these filters')
            ->assertDontSee('turnover');

        $figures = app(StatisticsQuery::class)->figuresOf($this->user, Bet::query());

        $this->assertNotContains($this->otherUsersBet->id, array_map(fn (BetFigures $bet): ?int => $bet->betId, $figures));
        $this->assertCount(5, $figures);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function list(array $query): Testable
    {
        return Livewire::actingAs($this->user)->withQueryParams($query)->test(Index::class);
    }

    private function bet(Bookmaker $bookmaker, string $event, string $odds, int $stake, ?SelectionResult $result, bool $freeBet = false): Bet
    {
        $factory = Bet::factory()
            ->forBookmaker($bookmaker)
            ->has(Selection::factory()->state(['position' => 1, 'event_name' => $event, 'odds' => $odds]), 'selections');

        if ($freeBet) {
            $factory = $factory->freeBet();
        }

        return ($result === null ? $factory : $factory->settled($result))->create(['stake' => $stake]);
    }
}
