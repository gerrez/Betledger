<?php

namespace Tests\Feature\Bets;

use App\Livewire\Bets\Create;
use App\Livewire\Bets\Edit;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * When a bet was placed (8.3): a new bet is placed when it is saved, and only the Edit
 * form shows and changes the placed time.
 */
class PlacedTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Bookmaker $bookmaker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['timezone' => 'Europe/Copenhagen']);
        $this->bookmaker = Bookmaker::factory()->for($this->user)->create();
    }

    public function test_a_new_bet_is_placed_when_it_is_saved_not_when_the_form_was_opened(): void
    {
        $this->travelTo('2026-11-20 19:00:00');
        $this->actingAs($this->user);

        $component = $this->fill(Livewire::test(Create::class));

        $this->travelTo('2026-11-20 19:10:25');
        $component->call('save')->assertHasNoErrors();

        $this->assertSame('2026-11-20 19:10:25', $this->user->bets()->sole()->getRawOriginal('placed_at'));
    }

    public function test_the_new_bet_form_holds_no_placed_time(): void
    {
        $this->actingAs($this->user);

        $component = Livewire::test(Create::class)
            ->assertDontSee('Time placed')
            ->assertDontSeeHtml('placed_date');

        $this->expectException(PublicPropertyNotFoundException::class);

        $component->set('placed_date', '2020-01-01');
    }

    public function test_bets_saved_with_save_and_add_another_get_their_own_times(): void
    {
        $this->travelTo('2026-11-20 19:00:00');
        $this->actingAs($this->user);

        $component = $this->fill(Livewire::test(Create::class))
            ->call('saveAndAddAnother')
            ->assertHasNoErrors();

        $this->travelTo('2026-11-20 19:04:30');
        $this->fill($component)->call('save')->assertHasNoErrors();

        $this->assertSame(
            ['2026-11-20 19:00:00', '2026-11-20 19:04:30'],
            $this->user->bets()->orderBy('id')->get()->map(fn (Bet $bet): string => $bet->getRawOriginal('placed_at'))->all(),
        );
    }

    public function test_a_copy_is_placed_when_it_is_saved(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single()->create(['placed_at' => '2026-11-01 12:00:00']);
        $this->travelTo('2026-11-20 19:00:00');
        $this->actingAs($this->user);

        $component = Livewire::withQueryParams(['from' => $bet->id])->test(Create::class);

        $this->travelTo('2026-11-20 19:07:00');
        $component->call('save')->assertHasNoErrors();

        $this->assertSame('2026-11-20 19:07:00', $this->user->bets()->whereKeyNot($bet->id)->sole()->getRawOriginal('placed_at'));
    }

    public function test_the_edit_form_changes_the_placed_time_in_local_time(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single()->create(['placed_at' => '2026-11-20 19:00:00']);
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->assertSee('Time placed')
            ->assertSet('placed_date', '2026-11-20')
            ->assertSet('placed_time', '20:00')
            ->set('placed_date', '2026-11-19')
            ->set('placed_time', '1830')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('placed_time', '18:30');

        $this->assertSame('2026-11-19 17:30:00', $bet->fresh()?->getRawOriginal('placed_at'));
    }

    public function test_saving_an_edit_keeps_the_placed_seconds_while_the_minute_is_unchanged(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single()->create(['placed_at' => '2026-11-20 19:00:42', 'stake' => 1000]);
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('stake', '25')
            ->call('save')
            ->assertHasNoErrors();

        $bet->refresh();
        $this->assertSame(2500, $bet->stake);
        $this->assertSame('2026-11-20 19:00:42', $bet->getRawOriginal('placed_at'));
    }

    public function test_the_edit_form_needs_a_valid_placed_date_and_time(): void
    {
        $bet = Bet::factory()->forBookmaker($this->bookmaker)->single()->create();
        $this->actingAs($this->user);

        Livewire::test(Edit::class, ['bet' => $bet])
            ->set('placed_date', '')
            ->set('placed_time', '')
            ->call('save')
            ->assertHasErrors(['placed_date' => 'required', 'placed_time' => 'required'])
            ->set('placed_date', '2026-02-30')
            ->set('placed_time', '24:00')
            ->call('save')
            ->assertHasErrors(['placed_date' => 'date_format', 'placed_time'])
            ->assertSee(['Enter a valid date.', 'Enter a 24-hour time, like 18:30.']);
    }

    private function fill(Testable $component): Testable
    {
        return $component
            ->set('bookmaker_id', (string) $this->bookmaker->id)
            ->set('selections.0.sport', 'Football')
            ->set('selections.0.event_name', 'Arsenal v Chelsea')
            ->set('selections.0.pick', 'Arsenal')
            ->set('selections.0.odds', '1.95')
            ->set('stake', '20');
    }
}
