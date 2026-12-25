<?php

namespace Tests\Feature\Charts;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Charts\Index;
use App\Livewire\Charts\LineChart;
use App\Livewire\Charts\ProfitDistributionChart;
use App\Livewire\Charts\RollingChart;
use App\Livewire\Statistics\Index as StatisticsIndex;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class FormAndSpreadTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-21 15:00:00');

        $this->user = User::factory()->create(['base_currency' => Currency::Eur, 'timezone' => 'Europe/Copenhagen']);
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
        $this->actingAs($this->user);
    }

    public function test_the_form_card_shows_roi_after_each_bet_from_the_first_full_window(): void
    {
        $this->bets('2026-09-01', 25, SelectionResult::Won);
        $this->bets('2026-09-02', 25, SelectionResult::Lost);
        $this->bets('2026-10-05', 1, SelectionResult::Lost);

        $page = Livewire::withQueryParams(['window' => '50'])->test(Index::class)
            ->assertSeeInOrder(['Am I improving?', 'Form over your last bets', 'ROI of the last 50 settled bets', 'After the last bet', '+20.0%', 'swings by roughly ±20 points', 'Where do I win or lose?']);

        // 25 won and 25 lost at 2.50 make 25 % of the turnover; then a loss replaces a win.
        $this->assertSame([['2 Sep 2026, 16:00', '+25.0%'], ['5 Oct 2026, 16:00', '+20.0%']], $this->rolling($page)->line?->tableRows());
        // No window was full before the first point, so the line starts there.
        $this->assertStringStartsWith('M500 ', (string) $this->rolling($page)->line?->line);
    }

    public function test_the_window_reaches_back_before_the_range_and_ends_on_the_figures_of_statistics(): void
    {
        $this->bets('2026-08-01', 10, SelectionResult::Lost);
        $this->bets('2026-09-01', 20, SelectionResult::Won);
        $this->bets('2026-09-02', 10, SelectionResult::Won, isFreeBet: true);
        $this->bets('2026-09-03', 19, SelectionResult::Lost);
        $this->bets('2026-10-05', 1, SelectionResult::Void);

        $page = Livewire::withQueryParams(['range' => 'month', 'window' => '50'])->test(Index::class);
        $rolling = $this->rolling($page);

        // The last 50 bets are those since 1 September, so Statistics has the same figures for them.
        $tiles = Livewire::withQueryParams(['range' => 'custom', 'from' => '2026-09-01'])->test(StatisticsIndex::class)->viewData('totals');
        $this->assertCount(1, $rolling->line->points ?? []);
        $this->assertSame($tiles->roi, $rolling->last);
        // The form when the range started, on the left edge: 50 bets with 1 more lost.
        $this->assertStringStartsWith('M0 ', (string) $rolling->line?->line);

        $page->set('form', 'strike')->assertSee('swings by roughly ±10 points');
        $this->assertSame($tiles->strikeRate, $this->rolling($page)->last);

        // Without the free bets the window goes on back to 1 August: 20 won and 29 lost.
        $page->call('toggleFreeBets');
        $this->assertSame('40.8%', $this->rolling($page)->last);
    }

    public function test_with_too_few_bets_the_card_says_how_many_more_are_needed(): void
    {
        $this->bets('2026-09-01', 40, SelectionResult::Won);
        $this->bets('2026-10-05', 20, SelectionResult::Won);

        Livewire::test(Index::class)->assertSee('This needs 100 settled bets. You have 60 so far, so 40 more to go.')
            ->set('window', '250')->assertSee('This needs 250 settled bets. You have 60 so far, so 190 more to go.')
            ->set('window', '50')->assertDontSee('more to go')
            // The bets before the range count towards the window.
            ->set('window', '100')->call('useRange', 'month')->assertSee('You have 60 so far');
    }

    public function test_a_window_without_a_figure_says_why(): void
    {
        $this->bets('2026-10-05', 50, SelectionResult::Void, isFreeBet: true);

        Livewire::withQueryParams(['window' => '50'])->test(Index::class)
            ->assertSee('were all free bets, which have no turnover, so there is no ROI.')
            ->set('form', 'strike')
            ->assertSee('None of the last 50 bets won or lost, so there is no strike rate.');
    }

    public function test_the_page_remembers_the_switches_and_ignores_unknown_values(): void
    {
        $this->bets('2026-10-05', 1, SelectionResult::Won);

        Livewire::test(Index::class)->set('form', 'strike')->set('window', '250');
        $this->get(route('charts'))->assertRedirect(route('charts', ['form' => 'strike', 'window' => '250']));

        $page = Livewire::withQueryParams(['form' => 'nonsense', 'window' => '7'])->test(Index::class);
        $this->assertSame([RollingChart::DEFAULT_WINDOW, false], [$this->rolling($page)->window, $this->rolling($page)->showsStrikeRate]);
        $this->get(route('charts'))->assertOk();
    }

    public function test_a_long_line_labels_only_as_many_points_as_can_be_pointed_at(): void
    {
        $points = array_map(fn (int $number): array => ['label' => "Bet {$number}", 'date' => "{$number}", 'value' => $number, 'text' => "{$number}"], range(1, 600));
        $chart = LineChart::through($points, 'Caption', 'Description', ['Bet', 'Value']);

        $this->assertSame(['1', '151', '301', '450', '600'], array_column($chart->dates, 'label'));
        $sameDay = LineChart::through(array_fill(0, 5, ['label' => 'Bet', 'date' => '5 Oct', 'value' => 1, 'text' => '1']), 'Caption', 'Description', ['Bet', 'Value']);
        $this->assertSame(['5 Oct'], array_column($sameDay->dates, 'label'));
        $this->assertSame(600, substr_count($chart->line, ' L'));
        $this->assertCount(LineChart::MAX_LABELLED, $chart->points);
        $this->assertSame(['Bet 2', 'Bet 4', 'Bet 7'], array_slice(array_column($chart->points, 'label'), 0, 3));
        $this->assertSame(['label' => 'Bet 600', 'value' => '600', 'left' => '100.0%'], array_slice($chart->points[249], 0, 3));
    }

    public function test_the_distribution_counts_the_bets_by_what_they_made(): void
    {
        $this->bets('2026-10-01', 2, SelectionResult::Won);
        $this->bets('2026-10-02', 3, SelectionResult::Lost);
        $this->bets('2026-10-03', 1, SelectionResult::Void);
        $this->bets('2026-10-04', 1, SelectionResult::Lost, isFreeBet: true);

        $page = Livewire::test(Index::class)->assertSeeInOrder(['Drawdown over time', 'Losing-run lengths', 'Profit per bet', 'this says nothing about losing runs']);
        $chart = $this->distribution($page);

        // −10.00 to +15.00: bands of 1.00 would be 26, so they are 2.00 wide.
        $this->assertSame(['Lost €8–€10', '3', '−€30.00'], $chart->tableRows()[0]);
        $this->assertSame(['Made exactly 0', '2', '€0.00'], $chart->tableRows()[5]);
        $this->assertSame(['Won up to €2', '0', '€0.00'], $chart->tableRows()[6]);
        $this->assertSame(['Won €14–€16', '2', '+€30.00'], $chart->tableRows()[13]);
        $this->assertSame(['loss', null, 'count', 'profit'], array_map(fn (int $bin): ?string => $chart->bins[$bin]['bar']['tone'] ?? null, [0, 1, 5, 13]));
        $this->assertSame([["\u{2212}6", '14.3%'], ['0', '39.3%'], ['6', '64.3%'], ['12', '85.7%']], array_map(fn (array $edge): array => [$edge['label'], $edge['left']], $chart->edges));

        $page->call('toggleFreeBets');
        $this->assertSame('1', $this->distribution($page)->tableRows()[5][1]);
    }

    public function test_the_cards_never_count_another_users_or_deleted_bets(): void
    {
        $this->bets('2026-09-01', 49, SelectionResult::Won);
        $this->bets('2026-10-05', 1, SelectionResult::Won);
        $this->bets('2026-10-06', 1, SelectionResult::Lost)[0]->delete();
        $theirs = Bookmaker::factory()->for(User::factory())->create();
        $this->bets('2026-09-02', 60, SelectionResult::Lost, bookmaker: $theirs);
        $this->bets('2026-10-07', 1, SelectionResult::Lost, bookmaker: $theirs);

        // Both the bets of the range and those the window reaches back to are the user's own.
        $page = Livewire::withQueryParams(['range' => 'month', 'window' => '50'])->test(Index::class);
        $this->assertSame([['5 Oct 2026, 16:00', '+150.0%']], $this->rolling($page)->line?->tableRows());
        $this->assertSame(1, array_sum(array_column($this->distribution($page)->bins, 'bets')));

        Livewire::withQueryParams(['bookmaker' => (string) $theirs->id])->test(Index::class)
            ->assertViewHas('distribution', null)
            ->assertSee('No settled bets match these filters');
    }

    public function test_the_charts_are_drawn_in_colours_that_have_a_dark_version(): void
    {
        $this->bets('2026-10-05', 30, SelectionResult::Won);
        $this->bets('2026-10-06', 30, SelectionResult::Lost);

        $html = Livewire::withQueryParams(['window' => '50'])->test(Index::class)->assertSeeHtml(['stroke-accent', 'fill-accent-soft', 'bg-loss-fill', 'bg-profit-fill'])->html();

        $this->assertDoesNotMatchRegularExpression('/(?:fill|stroke)="#|style="[^"]*color/', $html);
    }

    private function rolling(Testable $page): RollingChart
    {
        $chart = $page->viewData('rolling');
        $this->assertInstanceOf(RollingChart::class, $chart);

        return $chart;
    }

    private function distribution(Testable $page): ProfitDistributionChart
    {
        $chart = $page->viewData('distribution');
        $this->assertInstanceOf(ProfitDistributionChart::class, $chart);

        return $chart;
    }

    /**
     * Singles at 2.50 with a stake of 10.00 (won +15.00, lost −10.00), all decided at 16:00
     * on the day in the user's time zone.
     *
     * @return list<Bet>
     */
    private function bets(string $day, int $count, SelectionResult $result, bool $isFreeBet = false, ?Bookmaker $bookmaker = null): array
    {
        return array_values(Bet::factory()->count($count)->forBookmaker($bookmaker ?? $this->bookmaker)
            ->single('2.50')
            ->settled($result)
            ->create(['placed_at' => "{$day} 12:00", 'stake' => 1000, 'is_free_bet' => $isFreeBet])
            ->all());
    }
}
