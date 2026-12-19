<?php

namespace Tests\Feature\Bets;

use App\Domain\DateFormat;
use App\Livewire\Bets\Create;
use App\Livewire\Bets\Edit;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The bet form's dates are text in the user's date format (8.15), not the browser's
 * `type="date"`, and are saved as the same instants whatever the format.
 */
class BetFormDateFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['date_format' => DateFormat::MonthDayYear, 'timezone' => 'Europe/Copenhagen']);
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
    }

    public function test_starts_is_typed_in_the_users_format_and_saved_as_the_same_instant(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Create::class)
            ->set('bookmaker_id', (string) $this->bookmaker->id)
            ->set('selections.0.sport', 'Football')
            ->set('selections.0.event_name', 'Arsenal v Chelsea')
            ->set('selections.0.event_starts_date', '12/1/2026')
            ->set('selections.0.event_starts_time', '00:15')
            ->set('selections.0.pick', 'Arsenal')
            ->set('selections.0.odds', '2.00')
            ->set('stake', '10')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-11-30 23:15:00', Bet::sole()->selections()->sole()->getRawOriginal('event_starts_at'));
    }

    public function test_a_date_that_doesnt_exist_in_the_users_format_is_refused(): void
    {
        $this->travelTo('2026-12-19 12:00:00');
        $this->actingAs($this->user);

        Livewire::test(Create::class)
            ->set('bookmaker_id', (string) $this->bookmaker->id)
            ->set('selections.0.sport', 'Football')
            ->set('selections.0.event_name', 'Arsenal v Chelsea')
            ->set('selections.0.event_starts_date', '19/12/2026')
            ->set('selections.0.event_starts_time', '18:30')
            ->set('selections.0.pick', 'Arsenal')
            ->set('selections.0.odds', '2.00')
            ->set('stake', '10')
            ->call('save')
            ->assertHasErrors('selections.0.event_starts_date')
            ->assertSee('Enter a real date, like 12/19/2026.');

        $this->assertDatabaseCount('bets', 0);
    }

    public function test_the_edit_form_shows_and_saves_dates_in_the_users_format(): void
    {
        $this->user->forceFill(['date_format' => DateFormat::YearMonthDay])->save();
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single()->create(['placed_at' => '2026-10-14 16:30:00']);
        $bet->selections()->sole()->update(['event_starts_at' => '2026-10-15 17:00:00']);
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->assertSet('placed_date', '2026-10-14')
            ->assertSet('selections.0.event_starts_date', '2026-10-15')
            ->assertSeeHtml(['placeholder="yyyy-mm-dd"', 'data-date-input="yyyy-mm-dd"', 'data-date-picker'])
            ->assertDontSeeHtml('type="date" wire:model')
            ->set('placed_date', '2026/10/13')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-10-13 16:30:00', $bet->refresh()->getRawOriginal('placed_at'));
        $this->assertSame('2026-10-15 17:00:00', $bet->selections()->sole()->getRawOriginal('event_starts_at'));
    }

    public function test_a_valid_date_is_written_back_in_the_users_format(): void
    {
        $this->user->forceFill(['date_format' => DateFormat::DayMonthYear])->save();
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single()->create(['placed_at' => '2026-10-14 16:30:00']);
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->assertSet('placed_date', '14/10/2026')
            ->set('placed_date', '1.10.2026')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('placed_date', '01/10/2026');

        $this->assertSame('2026-10-01 16:30:00', $bet->refresh()->getRawOriginal('placed_at'));
    }
}
