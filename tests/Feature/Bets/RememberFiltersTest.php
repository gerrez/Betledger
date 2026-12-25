<?php

namespace Tests\Feature\Bets;

use App\Livewire\Bets\Feedback;
use App\Livewire\Bets\Index;
use App\Livewire\Charts\Index as ChartsIndex;
use App\Livewire\Statistics\Index as StatisticsIndex;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The bets list, Statistics and Charts opened without URL parameters (from the menu) come back
 * as the user last left them on this device; a URL with parameters wins.
 */
class RememberFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sport $sport;

    private Tipster $tipster;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->sport = Sport::factory()->for($this->user)->create();
        $this->tipster = Tipster::factory()->for($this->user)->create();
        $this->actingAs($this->user);
    }

    public function test_the_bets_list_comes_back_with_its_tab_search_filters_and_order(): void
    {
        Livewire::test(Index::class)
            ->set('status', 'settled')
            ->set('sort', 'oldest')
            ->set('search', 'arsenal')
            ->set('sport', (string) $this->sport->id)
            ->set('tipster', 'none')
            ->set('freeBets', 'exclude')
            ->set('closingOdds', 'missing');

        $this->get(route('dashboard'))->assertOk();

        $this->get('/bets')->assertRedirect("/bets?status=settled&sort=oldest&search=arsenal&sport={$this->sport->id}&tipster=none&free=exclude&closing=missing");
    }

    public function test_the_banner_from_the_previous_page_survives_the_redirect_to_the_remembered_list(): void
    {
        $bet = Bet::factory()->create(['user_id' => $this->user->id]);
        $this->get("/bets?sport={$this->sport->id}")->assertOk();

        // As after the request that flashed it (e.g. Save bet), which redirected to /bets.
        Feedback::deleted([$bet->id])->flash();
        session()->ageFlashData();

        $this->get('/bets')
            ->assertRedirect("/bets?sport={$this->sport->id}");

        $this->get("/bets?sport={$this->sport->id}")->assertSee(['Bet deleted.', 'Undo']);
    }

    public function test_the_bets_list_does_not_remember_its_page_or_where_it_was_opened_from(): void
    {
        $this->get("/bets?sport={$this->sport->id}&page=2&back=%2Fstatistics")->assertOk();

        $this->get('/bets')->assertRedirect("/bets?sport={$this->sport->id}");
    }

    public function test_statistics_comes_back_with_its_range_filters_free_bets_breakdown_and_order(): void
    {
        Livewire::test(StatisticsIndex::class)
            ->call('useRange', 'custom')
            ->set('from', '2026-01-01')
            ->set('to', '2026-03-31')
            ->set('sport', (string) $this->sport->id)
            ->call('toggleFreeBets')
            ->set('dimension', 'market')
            ->call('sortBreakdown', 'roi')
            ->call('sortBreakdown', 'roi');

        $this->get('/statistics')->assertRedirect("/statistics?range=custom&from=2026-01-01&to=2026-03-31&sport={$this->sport->id}&free=exclude&by=market&sort=roi&dir=asc");
    }

    public function test_charts_and_statistics_each_remember_their_own_range_and_filters(): void
    {
        Livewire::test(ChartsIndex::class)->call('useRange', 'year')->set('sport', (string) $this->sport->id);

        $this->get('/statistics')->assertOk();
        $this->get('/charts')->assertRedirect("/charts?range=year&sport={$this->sport->id}");

        Livewire::test(StatisticsIndex::class)->call('useRange', 'all')->set('tipster', (string) $this->tipster->id);

        $this->get('/statistics')->assertRedirect("/statistics?range=all&tipster={$this->tipster->id}");
        $this->get('/charts')->assertRedirect("/charts?range=year&sport={$this->sport->id}");

        // Each page's default range is left out of what it remembers: all time and 90 days.
        $this->get('/charts?range=all')->assertOk();
        $this->get('/statistics?range=90d')->assertOk();
        $this->get('/charts')->assertOk();
        $this->get('/statistics')->assertOk();
    }

    public function test_a_page_left_in_its_default_state_opens_as_it_is(): void
    {
        Livewire::test(Index::class)->set('status', 'settled')->set('status', 'open');
        Livewire::test(StatisticsIndex::class);

        $this->get('/bets')->assertOk();
        $this->get('/statistics')->assertOk();
    }

    public function test_a_url_with_parameters_wins_and_becomes_the_remembered_state(): void
    {
        $this->get("/bets?status=all&sport={$this->sport->id}")->assertOk();
        $this->get("/bets?tipster={$this->tipster->id}")->assertOk();
        $this->get('/bets')->assertRedirect("/bets?tipster={$this->tipster->id}");

        $this->get('/statistics?range=30d')->assertOk();
        $this->get("/statistics?by=tipster&sport={$this->sport->id}")->assertOk();
        $this->get('/statistics')->assertRedirect("/statistics?sport={$this->sport->id}&by=tipster");
    }

    public function test_clear_filters_forgets_the_remembered_filters(): void
    {
        Livewire::withQueryParams(['search' => 'arsenal', 'sport' => (string) $this->sport->id])
            ->test(Index::class)
            ->call('clearFilters');

        $this->get('/bets')->assertRedirect('/bets?search=arsenal');

        Livewire::withQueryParams(['search' => 'arsenal', 'sport' => (string) $this->sport->id])
            ->test(Index::class)
            ->call('clearAll');

        $this->get('/bets')->assertOk();

        Livewire::withQueryParams(['sport' => (string) $this->sport->id, 'tipster' => (string) $this->tipster->id])
            ->test(StatisticsIndex::class)
            ->call('clearFilters');

        $this->get('/statistics')->assertOk();
    }

    public function test_entries_and_imports_that_no_longer_exist_are_dropped(): void
    {
        $tag = Tag::factory()->for($this->user)->create();
        $otherUsersSport = Sport::factory()->create();
        Bet::factory()->for($this->user)->inImportBatch('batch-1')->create();

        $this->get("/bets?sport={$this->sport->id}&tipster={$this->tipster->id}&tag={$tag->id}&batch=batch-1")->assertOk();
        $this->tipster->delete();
        $tag->delete();
        $this->user->bets()->delete();

        $this->get('/bets')->assertRedirect("/bets?sport={$this->sport->id}");

        $this->get("/statistics?sport={$otherUsersSport->id}")->assertOk();

        $this->get('/statistics')->assertOk();
    }

    public function test_an_account_that_holds_no_bets_is_dropped_as_a_bookmaker_filter(): void
    {
        $wallet = Bookmaker::factory()->for($this->user)->wallet()->create();

        $this->get("/bets?status=all&bookmaker={$wallet->id}")->assertOk();

        $this->get('/bets')->assertRedirect('/bets?status=all');
    }

    public function test_the_pick_filter_is_remembered_exactly_however_long_the_pick(): void
    {
        foreach (['2.50', str_repeat('Æ', 255)] as $pick) {
            $this->get(route('bets.index', ['status' => 'settled', 'pick' => $pick]))->assertOk();

            $this->get('/bets')->assertRedirect('/bets?'.http_build_query(['status' => 'settled', 'pick' => $pick]));
        }

        Livewire::withQueryParams(['pick' => '2.50'])->test(Index::class)->assertSet('pick', '2.50')->call('removeFilter', 'pick');

        $this->get('/bets')->assertOk();
    }

    public function test_overlong_values_from_an_edited_url_are_not_remembered(): void
    {
        $this->get('/statistics?range=all&from='.str_repeat('9', 256))->assertOk();

        $this->get('/statistics')->assertRedirect('/statistics?range=all');
    }

    public function test_one_users_state_never_reaches_another(): void
    {
        $this->get("/bets?status=settled&sport={$this->sport->id}")->assertOk();
        $this->get("/statistics?range=all&sport={$this->sport->id}")->assertOk();

        $other = User::factory()->create();
        $this->actingAs($other);

        $this->get('/bets')->assertOk();
        $this->get('/statistics')->assertOk();

        $this->actingAs($this->user);

        $this->get('/bets')->assertRedirect("/bets?status=settled&sport={$this->sport->id}");
    }

    public function test_homes_open_bets_link_opens_the_open_tab_rather_than_the_remembered_list(): void
    {
        Bet::factory()->for($this->user)->create();

        $this->get(route('dashboard'))->assertOk()->assertSee('href="'.route('bets.index', ['status' => 'open']).'"', false);
    }

    public function test_logging_out_forgets_the_remembered_state(): void
    {
        $this->get("/bets?sport={$this->sport->id}")->assertOk();

        $this->post(route('logout'));
        $this->actingAs($this->user);

        $this->get('/bets')->assertOk();
    }
}
