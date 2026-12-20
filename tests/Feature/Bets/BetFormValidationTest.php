<?php

namespace Tests\Feature\Bets;

use App\Livewire\Bets\Create;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class BetFormValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_form_turns_off_the_browsers_own_validation(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('bets.create'))
            ->assertOk()
            ->assertSee('wire:submit="save"', false)
            ->assertSee('novalidate', false);
    }

    public function test_an_empty_save_reports_every_required_field_in_the_apps_own_words_and_scrolls_to_the_first(): void
    {
        $user = User::factory()->create();
        $bookmaker = Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Create::class)
            ->set('bookmaker_id', (string) $bookmaker->id)
            ->set('stake', '')
            ->call('save')
            ->assertHasErrors(['stake', 'selections.0.sport', 'selections.0.pick', 'selections.0.odds', 'selections.0.event_name'])
            ->assertSee('Enter the stake.')
            ->assertSee('Enter the sport.')
            ->assertSee('Enter what you backed.')
            ->assertSee('Enter the odds.')
            ->assertDispatched('scroll-to-first-error');
    }

    public function test_a_stake_error_goes_when_the_stake_is_corrected(): void
    {
        $component = $this->failedSave();

        $component->assertHasErrors(['stake', 'selections.0.odds'])
            ->set('stake', '10')
            ->assertHasNoErrors('stake')
            ->assertHasErrors('selections.0.odds');
    }

    public function test_a_still_wrong_stake_shows_the_new_problem(): void
    {
        $this->failedSave()
            ->assertSee('The stake can have at most 2 decimals, like 25.50.')
            ->set('stake', '0')
            ->assertHasErrors('stake')
            ->assertSee('The stake must be above 0.')
            ->assertDontSee('The stake can have at most 2 decimals');
    }

    public function test_odds_errors_clear_when_the_odds_are_corrected_and_a_decimal_comma_counts(): void
    {
        $this->failedSave()
            ->set('selections.0.odds', '1,95')
            ->assertHasNoErrors('selections.0.odds')
            ->assertSet('selections.0.odds', '1.95');
    }

    public function test_fields_without_errors_are_not_checked_while_typing(): void
    {
        $user = User::factory()->create();
        $bookmaker = Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Create::class)
            ->set('bookmaker_id', (string) $bookmaker->id)
            ->set('stake', '10.555')
            ->assertHasNoErrors();
    }

    public function test_the_payout_preview_says_what_it_needs(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Create::class)
            ->assertSee('Enter valid odds and a stake to see the payout.')
            ->set('stake', '10')
            ->set('selections.0.odds', '2')
            ->assertDontSee('Enter valid odds and a stake to see the payout.');
    }

    /**
     * A single with a stake of three decimals and no odds, after a failed save.
     */
    private function failedSave(): Testable
    {
        $user = User::factory()->create();
        $bookmaker = Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        return Livewire::test(Create::class)
            ->set('bookmaker_id', (string) $bookmaker->id)
            ->set('selections.0.sport', 'Football')
            ->set('selections.0.pick', 'Arsenal')
            ->set('selections.0.event_name', 'Arsenal v Chelsea')
            ->set('selections.0.odds', '1')
            ->set('stake', '10.555')
            ->call('save');
    }
}
