<?php

namespace Tests\Feature\Charts;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Charts\DrawdownChart;
use App\Livewire\Charts\Index;
use App\Livewire\Charts\LosingRunsChart;
use App\Livewire\Statistics\Index as StatisticsIndex;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class LosingRunsTest extends TestCase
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

    /**
     * Cumulative +15, +5, −5 (a fall of 20), −5 (void), −15 (a fall of 30), 0 (a fall of 15).
     */
    public function test_the_cards_show_the_drawdown_and_how_often_each_losing_run_happened(): void
    {
        $this->bet('2026-09-01 12:00', SelectionResult::Won);
        $this->bet('2026-09-02 12:00', SelectionResult::Lost);
        $this->bet('2026-09-02 12:00', SelectionResult::Lost);
        $this->bet('2026-09-02 13:00', SelectionResult::Void);
        $this->bet('2026-09-02 14:00', SelectionResult::Lost);
        $this->bet('2026-09-04 12:00', SelectionResult::Won);

        $this->get(route('charts'))
            ->assertOk()
            ->assertSeeInOrder(['Am I improving?', 'How bad do losing runs get?', 'Drawdown over time', 'Losing-run lengths', '3 losses in a row, once'])
            ->assertSeeInOrder([
                '<th scope="row">1 Sep 2026</th>', '<td>€0.00</td>',
                '<th scope="row">2 Sep 2026</th>', '<td>−€30.00</td>',
                '<th scope="row">3 Sep 2026</th>', '<td>−€30.00</td>',
                '<th scope="row">4 Sep 2026</th>', '<td>−€15.00</td>',
                '<th scope="row">After the last bet, 4 Sep 2026</th>', '<td>−€15.00</td>',
                '<th scope="row">1 loss</th>', '<td>never</td>',
                '<th scope="row">3 losses in a row</th>', '<td>once</td>',
            ], escape: false);
    }

    public function test_the_deepest_and_last_points_equal_the_risk_tiles_for_the_same_range_and_filters(): void
    {
        foreach (['2026-05-04' => 'WLLLW', '2026-08-03' => 'LLWWLVL', '2026-09-14' => 'LWWLLLLWL', '2026-10-05' => 'WWWLLVW'] as $day => $results) {
            foreach (str_split($results) as $index => $result) {
                $this->bet("{$day} 12:00", match ($result) {
                    'W' => SelectionResult::Won,
                    'L' => SelectionResult::Lost,
                    default => SelectionResult::Void,
                }, isFreeBet: $index % 4 === 3);
            }
        }

        foreach ([['range' => 'all'], ['range' => '90d'], ['range' => 'month'], ['range' => 'all', 'free' => 'exclude'], ['range' => 'custom', 'from' => '2026-08-01', 'to' => '2026-09-30']] as $query) {
            $tiles = array_column(Livewire::withQueryParams($query)->test(StatisticsIndex::class)->viewData('riskTiles'), 'value', 'label');
            $page = Livewire::withQueryParams($query)->test(Index::class);
            $drawdown = $this->drawdown($page);
            $values = array_column($drawdown->line->points ?? [], 'value');
            $message = (string) json_encode($query);

            $this->assertSame($tiles['Max drawdown'], $drawdown->deepest->text, $message);
            $this->assertContains($tiles['Max drawdown'], $values, $message);
            $this->assertSame($tiles['Current drawdown'], $drawdown->last->text, $message);
            $this->assertSame($tiles['Current drawdown'], end($values), $message);
            $this->assertSame($tiles['Longest losing streak'], (string) count($this->losingRuns($page)->runs), $message);
        }
    }

    public function test_the_drawdown_starts_again_from_zero_in_a_date_range(): void
    {
        $this->bet('2026-09-01 12:00', SelectionResult::Lost);
        $this->bet('2026-09-02 12:00', SelectionResult::Lost);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);

        $page = Livewire::test(Index::class);
        $this->assertSame('−€30.00', $this->drawdown($page)->deepest->text);

        $page->call('useRange', 'month');
        $this->assertSame('−€10.00', $this->drawdown($page)->deepest->text);
        $this->assertSame('1 loss, once', $this->losingRuns($page)->longest);
    }

    public function test_without_a_loss_the_cards_say_so(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Won);

        $this->get(route('charts'))->assertOk()->assertSee(['Your profit has never been below its best so far.', 'None of these bets lost.']);
    }

    public function test_the_cards_never_count_another_users_or_deleted_bets(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);
        $this->bet('2026-10-06 12:00', SelectionResult::Lost)->delete();
        $theirs = Bookmaker::factory()->for(User::factory())->create();
        $this->bet('2026-10-05 13:00', SelectionResult::Lost, bookmaker: $theirs);
        $this->bet('2026-10-07 12:00', SelectionResult::Lost, bookmaker: $theirs);

        $page = Livewire::test(Index::class);

        $this->assertSame(['−€10.00', '−€10.00'], array_column($this->drawdown($page)->line->points ?? [], 'value'));
        $this->assertSame('1 loss, once', $this->losingRuns($page)->longest);

        Livewire::withQueryParams(['bookmaker' => (string) $theirs->id])->test(Index::class)
            ->assertViewHas('drawdown', null)
            ->assertViewHas('losingRuns', null);
    }

    public function test_the_charts_are_drawn_in_colours_that_have_a_dark_version(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);
        $this->bet('2026-10-06 12:00', SelectionResult::Won);
        $this->bet('2026-10-07 12:00', SelectionResult::Lost);
        $this->bet('2026-10-08 12:00', SelectionResult::Lost);

        $html = Livewire::test(Index::class)->assertSeeHtml(['stroke-accent', 'fill-accent-soft', 'bg-loss-fill', 'bg-zinc-400'])->html();

        $this->assertDoesNotMatchRegularExpression('/(?:fill|stroke)="#|style="[^"]*color/', $html);
    }

    private function drawdown(Testable $page): DrawdownChart
    {
        $chart = $page->viewData('drawdown');
        $this->assertInstanceOf(DrawdownChart::class, $chart);

        return $chart;
    }

    private function losingRuns(Testable $page): LosingRunsChart
    {
        $chart = $page->viewData('losingRuns');
        $this->assertInstanceOf(LosingRunsChart::class, $chart);

        return $chart;
    }

    /**
     * A single at 2.50 with a stake of 10.00 (won +15.00, lost −10.00), decided at the given
     * time (UTC).
     */
    private function bet(string $at, SelectionResult $result, bool $isFreeBet = false, ?Bookmaker $bookmaker = null): Bet
    {
        return Bet::factory()->forBookmaker($bookmaker ?? $this->bookmaker)
            ->has(Selection::factory()->state(['position' => 1, 'odds' => '2.50']), 'selections')
            ->settled($result)
            ->create(['placed_at' => $at, 'stake' => 1000, 'is_free_bet' => $isFreeBet]);
    }
}
