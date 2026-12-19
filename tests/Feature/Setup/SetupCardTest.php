<?php

namespace Tests\Feature\Setup;

use App\Domain\AccountType;
use App\Domain\Currency;
use App\Livewire\Overview\SetupCard;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Home's 3-step setup card for a new account (8.8).
 */
class SetupCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_account_sees_the_card_with_the_currency_and_time_zone_step_open(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Set up BetLedger', 'Choose your currency and time zone', 'Base currency', 'Time zone', 'Save and continue', 'Add a bookmaker', 'Record your first bet'])
            ->assertDontSee(['No bets yet', 'Profit this month']);
    }

    public function test_step_one_saves_the_base_currency_and_time_zone(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(SetupCard::class)
            ->assertSet('currency', 'EUR')
            ->set('currency', 'DKK')
            ->set('timezone', 'Europe/Copenhagen')
            ->call('confirmPreferences')
            ->assertHasNoErrors()
            ->assertSee('DKK · Europe/Copenhagen')
            ->assertDontSee('Save and continue')
            ->assertSee(route('accounts.index', ['new' => 'bookmaker']), escape: false);

        $user->refresh();
        $this->assertSame(Currency::Dkk, $user->base_currency);
        $this->assertSame('Europe/Copenhagen', $user->timezone);
        $this->assertNotNull($user->preferences_confirmed_at);
    }

    public function test_step_one_refuses_an_unknown_time_zone_or_currency(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(SetupCard::class)
            ->set('currency', 'XYZ')
            ->set('timezone', 'Mars/Olympus_Mons')
            ->call('confirmPreferences')
            ->assertHasErrors(['currency', 'timezone' => 'timezone']);

        $this->assertNull($user->refresh()->preferences_confirmed_at);
    }

    public function test_step_one_keeps_a_base_currency_locked_by_deleted_bets(): void
    {
        $user = User::factory()->create();
        Bet::factory()->for($user)->create()->delete();
        $this->actingAs($user);

        Livewire::test(SetupCard::class)
            ->set('currency', 'DKK')
            ->call('confirmPreferences')
            ->assertHasErrors('currency');

        $this->assertSame(Currency::Eur, $user->refresh()->base_currency);
    }

    public function test_the_browsers_time_zone_is_suggested_only_while_the_step_is_open_and_the_zone_is_the_default(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(SetupCard::class)
            ->call('suggestTimezone', 'Not/A_Zone')
            ->assertSet('timezone', 'UTC')
            ->call('suggestTimezone', 'Europe/Copenhagen')
            ->assertSet('timezone', 'Europe/Copenhagen')
            ->call('suggestTimezone', 'America/New_York')
            ->assertSet('timezone', 'Europe/Copenhagen');

        $this->assertSame('UTC', $user->refresh()->timezone);

        $this->actingAs(User::factory()->preferencesConfirmed()->create());

        Livewire::test(SetupCard::class)
            ->call('suggestTimezone', 'Europe/Copenhagen')
            ->assertSet('timezone', 'UTC');
    }

    public function test_after_a_bookmaker_the_first_bet_is_the_next_step(): void
    {
        $user = User::factory()->preferencesConfirmed()->create();
        Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(SetupCard::class)
            ->assertSee('Added. More can be added')
            ->assertDontSee(route('accounts.index', ['new' => 'bookmaker']), escape: false)
            ->assertSee(route('bets.create'), escape: false);
    }

    public function test_a_wallet_is_not_a_bookmaker(): void
    {
        $user = User::factory()->preferencesConfirmed()->create();
        Bookmaker::factory()->for($user)->create(['type' => AccountType::Wallet]);
        $this->actingAs($user);

        Livewire::test(SetupCard::class)
            ->assertSee(route('accounts.index', ['new' => 'bookmaker']), escape: false);
    }

    public function test_the_card_is_gone_once_there_is_a_bookmaker_and_a_bet(): void
    {
        $user = User::factory()->create();
        Bet::factory()->for($user)->create();
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Set up BetLedger')
            ->assertSee('Profit this month');
    }

    public function test_another_users_bookmakers_and_bets_dont_count(): void
    {
        $other = User::factory()->preferencesConfirmed()->create();
        Bet::factory()->for($other)->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(['Set up BetLedger', 'Save and continue']);
    }
}
