<?php

namespace Tests\Feature\Charts;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Bets\Index as BetsIndex;
use App\Livewire\Charts\Index;
use App\Livewire\Charts\SportHeatmap;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class SportHeatmapTest extends TestCase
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

    public function test_each_sport_has_a_cell_per_month_and_an_accumulator_counts_under_each_of_its_sports(): void
    {
        $this->bet('2026-08-10 12:00', SelectionResult::Won);
        $this->bet('2026-08-11 12:00', SelectionResult::Won, [$this->football, $this->tennis]);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);

        $this->get(route('charts'))
            ->assertOk()
            ->assertSee(['Where do I win or lose?', 'Month × sport heatmap', 'Profit in EUR', 'the sports can add up to more than “All bets”']);

        $heatmap = $this->heatmap(Livewire::test(Index::class));

        $this->assertSame(['August 2026', 'September 2026', 'October 2026'], array_column($heatmap->months, 'name'));
        // Football has 3 bets, so it comes first. A single won at 2.50 makes +15.00, the accumulator (6.25) +52.50.
        $this->assertSame(['Football', 'Tennis'], array_column($heatmap->sports, 'name'));
        $this->assertSame(['+68', null, "\u{2212}10"], $this->texts($heatmap->sports[0]['cells']));
        $this->assertSame(['+53', null, null], $this->texts($heatmap->sports[1]['cells']));
        $this->assertSame(['+68', null, "\u{2212}10"], $this->texts($heatmap->all));
    }

    public function test_the_shade_follows_the_amount_and_the_sign_its_colour(): void
    {
        $this->bet('2026-09-10 12:00', SelectionResult::Won);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost);
        $this->bet('2026-10-06 12:00', SelectionResult::Void, [$this->tennis]);

        $heatmap = $this->heatmap(Livewire::test(Index::class));

        // +15.00 is the biggest amount, the deepest shade; −10.00 is two thirds of it.
        $this->assertSame([['profit', 5], ['loss', 4]], $this->shades($heatmap->sports[0]['cells']));
        // A void bet breaks even: a figure without a shade, unlike the month without tennis bets.
        $this->assertSame([null, ['even', 0]], $this->shades($heatmap->sports[1]['cells']));
        // The row of all bets is never shaded.
        $this->assertSame([['profit', 0], ['loss', 0]], $this->shades($heatmap->all));

        Livewire::test(Index::class)->assertSeeHtml(['bg-profit-fill/60', 'bg-loss-fill/45']);
    }

    public function test_the_switch_shows_roi_and_the_page_remembers_it(): void
    {
        $this->bet('2026-09-10 12:00', SelectionResult::Won);
        $this->bet('2026-10-05 12:00', SelectionResult::Lost, [$this->football]);
        $this->bet('2026-10-06 12:00', SelectionResult::Won, [$this->tennis], isFreeBet: true);

        $page = Livewire::test(Index::class)->set('measure', 'roi')->assertSee('ROI, by month of the event');
        $heatmap = $this->heatmap($page);

        $this->assertSame(['+150%', "\u{2212}100%"], $this->texts($heatmap->sports[0]['cells']));
        // Only a free bet: profit without turnover, so no ROI and no shade.
        $this->assertSame([null, '—'], $this->texts($heatmap->sports[1]['cells']));
        // Beyond ±50 % the shade is as deep as it gets.
        $this->assertSame([['profit', 5], ['loss', 5]], $this->shades($heatmap->sports[0]['cells']));

        parse_str((string) parse_url((string) $heatmap->sports[0]['cells'][0]['href'], PHP_URL_QUERY), $query);
        $this->assertSame('/charts?show=roi', $query['back']);

        $this->get(route('charts'))->assertRedirect(route('charts', ['show' => 'roi']));

        Livewire::withQueryParams(['show' => 'nonsense'])->test(Index::class)->assertSee('Profit in EUR');
    }

    public function test_a_cell_links_to_exactly_its_bets_with_the_pages_range_and_filters(): void
    {
        $this->bet('2026-09-03 12:00', SelectionResult::Won);
        $this->bet('2026-09-10 12:00', SelectionResult::Won);
        $this->bet('2026-09-11 12:00', SelectionResult::Won, [$this->football, $this->tennis]);
        $this->bet('2026-09-12 12:00', SelectionResult::Lost, [$this->tennis]);
        $this->bet('2026-09-13 12:00', SelectionResult::Won, isFreeBet: true);
        $this->bet('2026-09-14 12:00', null);
        $this->bet('2026-10-02 12:00', SelectionResult::Won);

        $page = Livewire::test(Index::class)
            ->call('useRange', 'custom')
            ->set('from', '2026-09-05')
            ->call('toggleFreeBets');
        $cell = $this->heatmap($page)->sports[0]['cells'][0];
        $this->assertSame('2 bets', $cell['betCount']);
        $page->assertSee('view 2 bets');

        parse_str((string) parse_url((string) $cell['href'], PHP_URL_QUERY), $query);
        $this->assertSame([
            'status' => 'settled', 'from' => '2026-09-05', 'to' => '2026-09-30', 'free' => 'exclude',
            'sport' => (string) $this->football->id, 'back' => '/charts?range=custom&from=2026-09-05&free=exclude',
        ], $query);
        $this->assertSame(2, Livewire::withQueryParams($query)->test(BetsIndex::class)->viewData('bets')->total());

        // All bets: the month's, of every sport.
        parse_str((string) parse_url((string) $this->heatmap($page)->all[0]['href'], PHP_URL_QUERY), $query);
        $this->assertArrayNotHasKey('sport', $query);
        $this->assertSame(3, Livewire::withQueryParams($query)->test(BetsIndex::class)->viewData('bets')->total());
    }

    public function test_filtered_by_a_sport_the_other_sports_of_its_accumulators_are_not_linked(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Won, [$this->football, $this->tennis]);

        $heatmap = $this->heatmap(Livewire::test(Index::class)->set('sport', (string) $this->tennis->id));
        $cells = array_combine(array_column($heatmap->sports, 'name'), array_map(fn (array $sport): ?string => $sport['cells'][0]['href'] ?? null, $heatmap->sports));

        $this->assertNull($cells['Football']);
        $this->assertStringContainsString("sport={$this->tennis->id}", (string) $cells['Tennis']);
        $this->assertNotNull($heatmap->all[0]['href'] ?? null);
    }

    public function test_the_heatmap_never_shows_another_users_bets(): void
    {
        $this->bet('2026-10-05 12:00', SelectionResult::Won);
        $other = User::factory()->create();
        $theirSport = Sport::factory()->for($other)->create(['name' => 'Curling']);
        Bet::factory()->forBookmaker(Bookmaker::factory()->for($other)->create())
            ->has(Selection::factory()->state(['position' => 1, 'sport_id' => $theirSport->id]), 'selections')
            ->settled()
            ->create(['placed_at' => '2026-07-01 12:00:00']);

        $page = Livewire::test(Index::class)->assertDontSee(['Curling', 'July 2026']);
        $heatmap = $this->heatmap($page);
        $this->assertSame(['Football'], array_column($heatmap->sports, 'name'));
        $this->assertSame(['1 bet'], array_column($heatmap->all, 'betCount'));

        $page->set('measure', 'roi')->set('sport', (string) $theirSport->id)->assertViewHas('heatmap', null)->assertDontSee('Curling');
    }

    private function heatmap(Testable $page): SportHeatmap
    {
        $heatmap = $page->viewData('heatmap');
        $this->assertInstanceOf(SportHeatmap::class, $heatmap);

        return $heatmap;
    }

    /**
     * @param  list<array{text: string}|null>  $cells
     * @return list<string|null>
     */
    private function texts(array $cells): array
    {
        return array_map(fn (?array $cell): ?string => $cell['text'] ?? null, $cells);
    }

    /**
     * @param  list<array{tone: string, level: int}|null>  $cells
     * @return list<array{string, int}|null>
     */
    private function shades(array $cells): array
    {
        return array_map(fn (?array $cell): ?array => $cell === null ? null : [$cell['tone'], $cell['level']], $cells);
    }

    /**
     * A bet with a stake of 10.00 and a selection at 2.50 per sport (so a single, or an
     * accumulator), decided at the given time (UTC) unless open.
     *
     * @param  list<Sport>|null  $sports
     */
    private function bet(string $at, ?SelectionResult $result, ?array $sports = null, bool $isFreeBet = false): Bet
    {
        $factory = Bet::factory()->forBookmaker($this->bookmaker);

        foreach ($sports ?? [$this->football] as $index => $sport) {
            $factory = $factory->has(Selection::factory()->state(['position' => $index + 1, 'odds' => '2.50', 'sport_id' => $sport->id]), 'selections');
        }

        return ($result === null ? $factory : $factory->settled($result))
            ->create(['placed_at' => $at, 'stake' => 1000, 'is_free_bet' => $isFreeBet]);
    }
}
