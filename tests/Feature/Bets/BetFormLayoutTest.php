<?php

namespace Tests\Feature\Bets;

use App\Livewire\Bets\Create;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The shorter bet form (8.3): the event as a line made from the teams, the start time
 * behind "+ Start time", and no tab bar.
 */
class BetFormLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const EVENT_FIELD = 'wire:model.blur="selections.0.event_name"';

    private const START_FIELD = 'wire:model.blur="selections.0.event_starts_date"';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['timezone' => 'Europe/Copenhagen']);
        Bookmaker::factory()->for($this->user)->create();
    }

    public function test_the_event_is_a_line_made_from_the_teams_until_edit_is_tapped(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Create::class)
            ->assertSeeHtml(self::EVENT_FIELD)
            ->set('selections.0.teams', ['Arsenal', 'Chelsea'])
            ->assertSee('Arsenal v Chelsea')
            ->assertDontSeeHtml(self::EVENT_FIELD)
            ->call('editEventName', 0)
            ->assertSet('selections.0.editing_event', true)
            ->assertSeeHtml(self::EVENT_FIELD);
    }

    public function test_an_event_name_that_differs_from_the_teams_is_a_field(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Create::class)
            ->set('selections.0.teams', ['Arsenal', 'Chelsea'])
            ->set('selections.0.event_name', 'FA Cup final')
            ->assertSeeHtml(self::EVENT_FIELD);
    }

    public function test_start_time_opens_the_start_fields_at_todays_local_date(): void
    {
        $this->travelTo('2026-11-22 23:30:00');
        $this->actingAs($this->user);

        Livewire::test(Create::class)
            ->assertDontSeeHtml(self::START_FIELD)
            ->assertSee('Start time')
            ->call('addStartTime', 0)
            ->assertSet('selections.0.event_starts_date', '23/11/2026')
            ->assertSet('selections.0.event_starts_time', '')
            ->assertSeeHtml(self::START_FIELD);
    }

    public function test_a_bet_with_a_start_shows_the_start_fields(): void
    {
        $bet = Bet::factory()->for($this->user)->single()->create();
        $bet->selections()->update(['event_starts_at' => '2026-11-30 18:00:00']);
        $this->actingAs($this->user);

        Livewire::withQueryParams(['from' => $bet->id])->test(Create::class)
            ->assertSeeHtml(self::START_FIELD);
    }

    public function test_the_bet_form_has_no_tab_bar(): void
    {
        $bet = Bet::factory()->for($this->user)->single()->create();
        $this->actingAs($this->user);

        $this->assertSame(1, $this->mainNavigations(route('bets.create')), 'New bet keeps only the desktop sidebar.');
        $this->assertSame(1, $this->mainNavigations(route('bets.edit', $bet)), 'Edit bet keeps only the desktop sidebar.');
        $this->assertSame(2, $this->mainNavigations(route('bets.show', $bet)), 'Other pages keep the tab bar.');
    }

    private function mainNavigations(string $url): int
    {
        return substr_count((string) $this->get($url)->assertOk()->getContent(), 'aria-label="Main"');
    }
}
