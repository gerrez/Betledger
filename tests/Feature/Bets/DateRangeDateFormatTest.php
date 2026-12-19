<?php

namespace Tests\Feature\Bets;

use App\Domain\DateFormat;
use App\Livewire\Bets\Index as BetsIndex;
use App\Livewire\Statistics\Index as StatisticsIndex;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The From/To fields of the bets list and Statistics are text in the user's date format
 * (8.15), while `from` and `to`, the URL and the remembered filters (8.14) stay ISO.
 */
class DateRangeDateFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-21 15:00:00');
        $this->user = User::factory()->create(['date_format' => DateFormat::MonthDayYear]);
        $bookmaker = Bookmaker::factory()->for($this->user)->create();
        Bet::factory()->forBookmaker($bookmaker)->settled()->create(['placed_at' => '2026-10-05 12:00:00']);
        $this->actingAs($this->user);
    }

    public function test_a_typed_date_sets_the_iso_filter_and_a_half_typed_one_leaves_it_alone(): void
    {
        Livewire::test(BetsIndex::class)
            ->set('status', 'all')
            ->set('fromTyped', '10/05/2026')
            ->assertSet('from', '2026-10-05')
            ->set('toTyped', '10/1')
            ->assertSet('to', '')
            ->assertHasErrors(['toTyped'])
            ->assertSee('Enter a real date, like 10/21/2026.')
            ->set('toTyped', '10/31/2026')
            ->assertSet('to', '2026-10-31')
            ->assertHasNoErrors()
            ->set('toTyped', '02/31/2026')
            ->assertSet('to', '2026-10-31')
            ->assertHasErrors(['toTyped'])
            ->set('toTyped', '')
            ->assertSet('to', '')
            ->assertSet('fromTyped', '10/05/2026');
    }

    public function test_the_fields_show_an_iso_url_in_the_users_format_and_ignore_a_bad_one(): void
    {
        Livewire::withQueryParams(['from' => '2026-10-05', 'to' => '2026-10-31'])
            ->test(BetsIndex::class)
            ->assertSet('fromTyped', '10/05/2026')
            ->assertSet('toTyped', '10/31/2026')
            ->call('removeFilter', 'dates')
            ->assertSet('from', '')
            ->assertSet('fromTyped', '')
            ->assertSet('toTyped', '');

        Livewire::withQueryParams(['from' => '2026-02-31', 'to' => 'nonsense'])
            ->test(BetsIndex::class)
            ->assertSet('fromTyped', '')
            ->assertSet('toTyped', '');
    }

    public function test_clearing_the_filters_empties_the_typed_dates(): void
    {
        Livewire::test(BetsIndex::class)
            ->set('fromTyped', '10/05/2026')
            ->call('clearFilters')
            ->assertSet('from', '')
            ->assertSet('fromTyped', '');
    }

    public function test_statistics_takes_typed_dates_in_every_format(): void
    {
        $this->user->forceFill(['date_format' => DateFormat::DayMonthYear])->save();

        Livewire::test(StatisticsIndex::class)
            ->call('useRange', 'custom')
            ->assertSet('from', '2026-07-24')
            ->assertSet('fromTyped', '24/07/2026')
            ->assertSet('toTyped', '21/10/2026')
            ->set('fromTyped', '5/10/2026')
            ->assertSet('from', '2026-10-05')
            ->set('toTyped', '2026-10-20')
            ->assertSet('to', '2026-10-20')
            ->set('toTyped', '31/02/2026')
            ->assertSet('to', '2026-10-20')
            ->assertHasErrors(['toTyped'])
            ->assertSee('Enter a real date, like 21/10/2026.');
    }
}
