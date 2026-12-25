<?php

namespace Tests\Feature\Statistics;

use App\Domain\Currency;
use App\Domain\Settlement\SelectionResult;
use App\Livewire\Charts\Index as ChartsIndex;
use App\Livewire\Statistics\Index;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A mistyped year in a custom date range, such as 0202 for 2026, is not a date: the
 * profit chart would otherwise build a point for every month since that year.
 */
class MistypedYearTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-28 12:00:00');
        $this->user = User::factory()->create(['timezone' => 'UTC', 'base_currency' => Currency::Eur]);

        $bookmaker = Bookmaker::factory()->for($this->user)->create(['currency' => Currency::Eur]);

        foreach (['2026-09-10 12:00:00', '2026-11-20 12:00:00'] as $eventAt) {
            $bet = Bet::factory()->forBookmaker($bookmaker)->single('2.00')->settled(SelectionResult::Won)->create(['stake' => 1000, 'placed_at' => $eventAt]);
            $bet->selections()->update(['event_starts_at' => $eventAt]);
            $bet->syncEventAt()->save();
        }

        $this->actingAs($this->user);
    }

    public function test_a_mistyped_first_year_in_the_url_draws_from_the_first_bet(): void
    {
        Livewire::withQueryParams(['range' => 'custom', 'from' => '0202-12-01', 'to' => '2026-11-28'])
            ->test(Index::class)
            // By week, from the first bet's to the range's end; 0202 would mean months.
            ->assertSee('Cumulative, by week of the event')
            ->assertSee('Cumulative profit over 12 weeks')
            ->assertSee('Until 28 Nov 2026');
    }

    public function test_a_mistyped_last_year_in_the_url_draws_up_to_the_last_bet(): void
    {
        Livewire::withQueryParams(['range' => 'custom', 'from' => '2026-09-01', 'to' => '9999-12-31'])
            ->test(Index::class)
            // From the range's start to the last bet's week.
            ->assertSee('Cumulative profit over 12 weeks')
            ->assertSee('From 1 Sep 2026');
    }

    public function test_a_mistyped_year_typed_in_a_date_field_shows_an_error_and_changes_nothing(): void
    {
        foreach ([Index::class, ChartsIndex::class] as $page) {
            Livewire::test($page)
                ->call('useRange', 'custom')
                ->set('fromTyped', '01/09/2026')
                ->set('fromTyped', '01/09/0202')
                ->assertHasErrors('fromTyped')
                ->assertSee('Enter a real date, like 28/11/2026.')
                ->assertSet('from', '2026-09-01')
                ->set('toTyped', '28/11/2026')
                ->set('toTyped', '28/11/2206')
                ->assertHasErrors('toTyped')
                ->assertSet('to', '2026-11-28');
        }
    }

    public function test_a_range_within_reason_still_starts_where_it_says(): void
    {
        Livewire::withQueryParams(['range' => 'custom', 'from' => '2026-01-01', 'to' => '2026-12-31'])
            ->test(Index::class)
            ->assertSee('Cumulative profit over 12 months');
    }
}
