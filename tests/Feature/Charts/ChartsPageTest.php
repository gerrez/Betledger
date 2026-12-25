<?php

namespace Tests\Feature\Charts;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Index as BetsIndex;
use App\Livewire\Charts\Index;
use App\Livewire\Charts\MonthlyChart;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ChartsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    private Sport $football;

    private Sport $tennis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-21 15:00:00');

        $this->user = User::factory()->create(['base_currency' => Currency::Eur, 'timezone' => 'Europe/Copenhagen']);
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
        $this->football = Sport::factory()->for($this->user)->create(['name' => 'Football']);
        $this->tennis = Sport::factory()->for($this->user)->create(['name' => 'Tennis']);
        $this->actingAs($this->user);
    }

    public function test_each_month_shows_its_profit_roi_and_bet_count(): void
    {
        $this->bet('2026-08-10 12:00', SelectionResult::Won);
        $this->bet('2026-08-20 12:00', SelectionResult::Lost);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);
        $this->bet('2026-10-06 12:00', null);

        $this->get(route('charts'))
            ->assertOk()
            ->assertSee(['All amounts in your base currency, EUR', 'Am I improving?', 'Profit and ROI per month'])
            // Two stakes of 10.00: won at 2.50 (+15.00) and lost (−10.00).
            ->assertSeeInOrder(['<th scope="row">August 2026</th>', '<td>+€5.00</td>', '<td>+25.0%</td>', '<td>2</td>'], escape: false)
            ->assertSeeInOrder(['<th scope="row">October 2026</th>', '<td>−€10.00</td>', '<td>−100.0%</td>', '<td>1</td>'], escape: false);
    }

    public function test_a_month_without_bets_shows_as_an_empty_month_that_is_not_linked(): void
    {
        $this->bet('2026-08-10 12:00', SelectionResult::Won);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);

        $page = Livewire::test(Index::class);
        $months = $this->months($page);

        $this->assertSame(['August 2026' => 1, 'September 2026' => 0, 'October 2026' => 1], array_column($months, 'bets', 'name'));
        $this->assertNull($months[1]['href']);
        $page->assertSeeHtmlInOrder(['<th scope="row">September 2026</th>', '<td>—</td>', '<td>—</td>', '<td>0</td>'])
            ->assertDontSee('September 2026: view');
    }

    public function test_a_bet_counts_in_the_month_it_was_decided_in_the_users_time_zone(): void
    {
        // 1 October 00:30 in Copenhagen.
        $this->bet('2026-09-30 22:30', SelectionResult::Won);

        $this->assertSame(['October 2026'], array_column($this->months(Livewire::test(Index::class)), 'name'));
    }

    public function test_the_page_opens_on_all_time_and_follows_the_range_and_filters(): void
    {
        $this->bet('2024-03-10 12:00', SelectionResult::Won);
        $this->bet('2026-10-05 12:00', SelectionResult::Won, sport: $this->tennis);
        $this->bet('2026-10-06 12:00', SelectionResult::Won, isFreeBet: true);

        $page = Livewire::test(Index::class)->assertSee(['All time', 'All dates']);
        $this->assertCount(32, $this->months($page));

        $page->call('useRange', '90d');
        $this->assertSame(['October 2026' => 2], array_column($this->months($page), 'bets', 'name'));

        $page->call('toggleFreeBets')->assertSee('No free bets');
        $this->assertSame(['October 2026' => 1], array_column($this->months($page), 'bets', 'name'));

        $page->set('sport', (string) $this->football->id)
            ->assertSee(['Sport: Football', 'No settled bets match these filters'])
            ->assertViewHas('monthly', null)
            ->call('clearFilters')
            ->assertDontSee('No settled bets match these filters');
    }

    public function test_a_month_links_to_exactly_its_bets_with_the_pages_range_and_filters(): void
    {
        $this->bet('2026-09-03 12:00', SelectionResult::Won);
        $this->bet('2026-09-10 12:00', SelectionResult::Won);
        $this->bet('2026-09-11 12:00', SelectionResult::Lost, sport: $this->tennis);
        $this->bet('2026-09-12 12:00', null);
        $this->bet('2026-10-02 12:00', SelectionResult::Won);

        $page = Livewire::test(Index::class)
            ->call('useRange', 'custom')
            ->set('from', '2026-09-05')
            ->set('sport', (string) $this->football->id);
        $month = $this->months($page)[0];

        $this->assertSame(['September 2026', 1], [$month['name'], $month['bets']]);
        $page->assertSee('September 2026: view its 1 settled bet');

        parse_str((string) parse_url((string) $month['href'], PHP_URL_QUERY), $query);
        $charts = "/charts?range=custom&from=2026-09-05&sport={$this->football->id}";
        $this->assertSame(['status' => 'settled', 'from' => '2026-09-05', 'to' => '2026-09-30', 'sport' => (string) $this->football->id, 'back' => $charts], $query);

        $list = Livewire::withQueryParams($query)->test(BetsIndex::class)
            ->assertSee('Back to charts')
            ->assertSeeHtml('href="'.e($charts).'"');
        $this->assertSame(1, $list->viewData('bets')->total());
    }

    public function test_the_page_never_shows_another_users_bets_or_lists(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Won);
        $other = User::factory()->create();
        $theirSport = Sport::factory()->for($other)->create(['name' => 'Curling']);
        Bet::factory()->forBookmaker(Bookmaker::factory()->for($other)->create(['name' => 'Their bookie']))
            ->has(Selection::factory()->state(['position' => 1, 'sport_id' => $theirSport->id]), 'selections')
            ->settled()
            ->create(['placed_at' => '2026-07-01 12:00:00']);

        $page = Livewire::test(Index::class)->assertDontSee(['Curling', 'Their bookie', 'July 2026']);
        $this->assertSame(['October 2026' => 1], array_column($this->months($page), 'bets', 'name'));

        Livewire::withQueryParams(['sport' => (string) $theirSport->id])->test(Index::class)
            ->assertSee(['Sport: unknown', 'No settled bets match these filters'])
            ->assertDontSee('Curling');
    }

    public function test_deleted_bets_do_not_count(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Won);
        $this->bet('2026-09-05 12:00', SelectionResult::Won)->delete();

        $this->assertSame(['October 2026' => 1], array_column($this->months(Livewire::test(Index::class)), 'bets', 'name'));
    }

    public function test_the_chart_is_drawn_in_colours_that_have_a_dark_version(): void
    {
        $this->bet('2026-09-05 12:00', SelectionResult::Won);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);

        $html = Livewire::test(Index::class)
            ->assertSeeHtml(['bg-profit-fill', 'bg-loss-fill', 'stroke-line', 'stroke-zinc-300 dark:stroke-zinc-600'])
            ->html();

        $this->assertDoesNotMatchRegularExpression('/(?:fill|stroke)="#|style="[^"]*color/', $html);
    }

    public function test_without_bets_or_settled_bets_the_page_says_so(): void
    {
        $this->get(route('charts'))->assertOk()->assertSee('No charts yet')->assertDontSee('Profit and ROI per month');

        $this->bet('2026-10-05 12:00', null);

        $this->get(route('charts'))->assertOk()->assertSee('No settled bets in this date range')->assertDontSee(['No charts yet', 'Profit and ROI per month']);
    }

    public function test_the_sidebar_and_on_phones_statistics_lead_to_the_page(): void
    {
        $current = fn (string $route): string => '/href="'.preg_quote(route($route), '/').'"\s+wire:navigate\s+aria-current="page"/';

        $html = (string) $this->get(route('charts'))->assertOk()->assertSee('<span class="sr-only">Back to </span>Statistics', escape: false)->getContent();
        $this->assertMatchesRegularExpression($current('charts'), $html);
        $this->assertSame(1, preg_match_all($current('statistics'), $html), 'Only the phone tab bar marks Stats as current.');

        $html = (string) $this->get(route('statistics'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'href="'.route('charts').'"'), 'The sidebar and the link for phones.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function months(Testable $page): array
    {
        $chart = $page->viewData('monthly');
        $this->assertInstanceOf(MonthlyChart::class, $chart);

        return $chart->months;
    }

    /**
     * A single at 2.50 with a stake of 10.00, decided at the given time (UTC) unless open.
     */
    private function bet(string $at, ?SelectionResult $result, ?Sport $sport = null, bool $isFreeBet = false): Bet
    {
        $factory = Bet::factory()->forBookmaker($this->bookmaker)
            ->has(Selection::factory()->state(['position' => 1, 'odds' => '2.50', 'sport_id' => ($sport ?? $this->football)->id]), 'selections');

        return ($result === null ? $factory : $factory->settled($result))
            ->create(['placed_at' => $at, 'stake' => 1000, 'is_free_bet' => $isFreeBet]);
    }
}
