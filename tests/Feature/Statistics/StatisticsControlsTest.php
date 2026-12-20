<?php

namespace Tests\Feature\Statistics;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Statistics\DateRange;
use App\Livewire\Statistics\Index;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Sport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The statistics page's controls (8.9): the range picker with its dates, "Today" in the
 * user's time zone, the range in the URL, and the filters sheet's chips.
 */
class StatisticsControlsTest extends TestCase
{
    use RefreshDatabase;

    private User $copenhagen;

    private User $utc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->copenhagen = User::factory()->create(['timezone' => 'Europe/Copenhagen', 'base_currency' => Currency::Eur]);
        $this->utc = User::factory()->create(['timezone' => 'UTC', 'base_currency' => Currency::Eur]);

        foreach ([$this->copenhagen, $this->utc] as $user) {
            // 23:50 on 22 November in Copenhagen (+01:00), and 00:10 on 23 November.
            $this->settledBet($user, profitStake: 1000, eventAt: '2026-11-22 22:50:00');
            $this->settledBet($user, profitStake: 2000, eventAt: '2026-11-22 23:10:00');
        }
    }

    public function test_today_is_the_users_today_just_after_midnight(): void
    {
        $this->travelTo('2026-11-22 23:30:00'); // 00:30 on 23 November in Copenhagen

        $this->actingAs($this->copenhagen);
        Livewire::test(Index::class)
            ->call('useRange', 'today')
            ->assertSee(['Date range: Today', '23 Nov 2026', '1 settled bet', '+€20.00'])
            ->assertDontSee('+€30.00');

        $this->actingAs($this->utc);
        Livewire::test(Index::class)
            ->call('useRange', 'today')
            ->assertSee(['22 Nov 2026', '2 settled bets', '+€30.00']);
    }

    public function test_today_is_the_users_today_just_before_midnight(): void
    {
        $this->travelTo('2026-11-22 22:55:00'); // 23:55 on 22 November in Copenhagen

        $this->actingAs($this->copenhagen);
        Livewire::test(Index::class)
            ->call('useRange', 'today')
            ->assertSee(['22 Nov 2026', '1 settled bet', '+€10.00'])
            ->call('useRange', 'custom')
            ->assertSet('from', '2026-11-22')
            ->assertSet('to', '2026-11-22');
    }

    public function test_the_range_picker_shows_the_chosen_ranges_dates(): void
    {
        $this->travelTo('2026-11-28 12:00:00');
        $this->actingAs($this->utc);

        Livewire::test(Index::class)
            ->assertSee(['Date range: 90 days', '31 Aug – 28 Nov 2026', 'settled bets count on the date of their event'])
            ->call('useRange', 'last-year')
            ->assertSee(['Date range: Last year', '1 Jan – 31 Dec 2025'])
            ->call('useRange', 'custom')
            ->assertSee(['Date range: Custom', '1 Jan – 31 Dec 2025'])
            ->set('from', '')
            ->assertSee('Until 31 Dec 2025')
            ->call('useRange', 'all')
            ->assertSee('All dates');
    }

    public function test_the_chosen_range_is_kept_in_the_url_and_remembered(): void
    {
        $this->travelTo('2026-11-28 12:00:00');
        $this->actingAs($this->utc);

        Livewire::withQueryParams(['range' => 'today'])
            ->test(Index::class)
            ->assertSet('range', 'today')
            ->assertViewHas('selectedRange', DateRange::Today)
            ->assertViewHas('pageUrl', '/statistics?range=today')
            ->call('useRange', '30d')
            ->assertSet('range', '30d')
            ->assertViewHas('pageUrl', '/statistics?range=30d')
            ->call('useRange', '90d')
            ->assertViewHas('pageUrl', '/statistics')
            ->call('useRange', 'nonsense')
            ->assertSet('range', '90d');

        Livewire::withQueryParams(['range' => 'nonsense'])
            ->test(Index::class)
            ->assertViewHas('selectedRange', DateRange::Last90Days)
            ->assertSee('Date range: 90 days');

        $this->get('/statistics?range=today')->assertOk()->assertSee('Date range: Today');
        $this->get('/statistics')->assertRedirect('/statistics?range=today');
    }

    public function test_filters_in_use_show_as_chips_that_remove_them(): void
    {
        $this->travelTo('2026-11-28 12:00:00');
        $football = Sport::factory()->for($this->utc)->create(['name' => 'Football']);
        $this->actingAs($this->utc);

        Livewire::test(Index::class)
            ->assertViewHas('chips', [])
            ->assertSee(['Filters', 'Show 2 bets'])
            ->set('sport', (string) $football->id)
            ->call('toggleFreeBets')
            ->set('type', 'accumulator')
            ->assertViewHas('chips', [
                ['filter' => 'sport', 'label' => 'Sport: Football'],
                ['filter' => 'type', 'label' => 'Accumulators'],
                ['filter' => 'freeBets', 'label' => 'No free bets'],
            ])
            ->assertSee(['Filters · 3', 'Remove filter Sport: Football', 'No bets match these filters'])
            ->call('removeFilter', 'freeBets')
            ->assertSet('freeBets', 'include')
            ->call('removeFilter', 'range')
            ->assertSet('range', '90d')
            ->call('removeFilter', 'sport')
            ->assertSet('sport', '')
            ->assertSet('type', 'accumulator')
            ->call('toggleFreeBets')
            ->call('clearFilters')
            ->assertSet('type', '')
            ->assertSet('freeBets', 'include')
            ->assertViewHas('chips', []);
    }

    public function test_a_chip_never_names_another_users_entry(): void
    {
        $othersSport = Sport::factory()->for($this->copenhagen)->create(['name' => 'Curling']);
        $this->actingAs($this->utc);

        Livewire::test(Index::class)
            ->set('sport', (string) $othersSport->id)
            ->assertViewHas('chips', [['filter' => 'sport', 'label' => 'Sport: unknown']])
            ->assertDontSee('Curling');
    }

    public function test_the_chart_comes_straight_after_the_kpi_tiles_and_risk_comes_last(): void
    {
        $this->travelTo('2026-11-28 12:00:00');
        $this->actingAs($this->utc);

        Livewire::test(Index::class)
            ->assertSeeInOrder(['Average odds', 'Open', 'Profit over time', 'Breakdown', 'Odds ranges', 'Closing line value', 'Max drawdown']);
    }

    /**
     * A won bet at odds 2.00, so its profit equals its stake, decided at the instant (UTC).
     */
    private function settledBet(User $user, int $profitStake, string $eventAt): void
    {
        $bookmaker = Bookmaker::factory()->for($user)->create();
        $bet = Bet::factory()->forBookmaker($bookmaker)->single('2.00')->settled(SelectionResult::Won)->create([
            'stake' => $profitStake,
            'placed_at' => CarbonImmutable::parse($eventAt, 'UTC')->subDay(),
        ]);
        $bet->selections()->update(['event_starts_at' => $eventAt]);
        $bet->syncEventAt()->save();
    }
}
