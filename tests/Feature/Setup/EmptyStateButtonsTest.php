<?php

namespace Tests\Feature\Setup;

use App\Domain\AccountType;
use App\Livewire\Accounts\Index as AccountsIndex;
use App\Livewire\Settings\BaseCurrency;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every empty state's button leads to the first setup step that isn't done (8.8).
 */
class EmptyStateButtonsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return [
            'bets' => ['bets.index'],
            'statistics' => ['statistics'],
            'charts' => ['charts'],
            'new bet' => ['bets.create'],
        ];
    }

    #[DataProvider('pages')]
    public function test_before_step_one_the_button_leads_home(string $page): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route($page))
            ->assertOk()
            ->assertSee(['Set up BetLedger', route('dashboard')])
            ->assertDontSee(route('accounts.index', ['new' => 'bookmaker']), escape: false);
    }

    #[DataProvider('pages')]
    public function test_without_a_bookmaker_the_button_adds_one(string $page): void
    {
        $this->actingAs(User::factory()->preferencesConfirmed()->create());

        $this->get(route($page))
            ->assertOk()
            ->assertSee(['Add a bookmaker', route('accounts.index', ['new' => 'bookmaker'])], escape: false);
    }

    public function test_with_a_bookmaker_the_bets_and_statistics_buttons_record_the_first_bet(): void
    {
        $user = User::factory()->preferencesConfirmed()->create();
        Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        foreach (['bets.index', 'statistics', 'charts'] as $page) {
            $this->get(route($page))
                ->assertOk()
                ->assertSee(['New bet', route('bets.create')])
                ->assertDontSee(route('accounts.index', ['new' => 'bookmaker']), escape: false);
        }
    }

    public function test_with_only_inactive_bookmakers_the_bet_form_still_sends_the_user_to_accounts(): void
    {
        $user = User::factory()->preferencesConfirmed()->create();
        Bookmaker::factory()->for($user)->create(['is_active' => false]);
        $this->actingAs($user);

        $this->get(route('bets.create'))
            ->assertOk()
            ->assertSee(['Add a bookmaker first', route('accounts.index', ['new' => 'bookmaker'])], escape: false);
    }

    public function test_the_add_a_bookmaker_link_opens_the_form(): void
    {
        $this->actingAs(User::factory()->preferencesConfirmed()->create());

        Livewire::withQueryParams(['new' => 'bookmaker'])
            ->test(AccountsIndex::class)
            ->assertSet('showForm', true)
            ->assertSet('type', AccountType::Bookmaker->value);

        Livewire::withQueryParams([])->test(AccountsIndex::class)->assertSet('showForm', false);
    }

    public function test_saving_the_first_bookmaker_offers_the_first_bet(): void
    {
        $user = User::factory()->preferencesConfirmed()->create();
        $this->actingAs($user);

        $page = Livewire::test(AccountsIndex::class)
            ->call('create')
            ->set('type', AccountType::Wallet->value)
            ->set('name', 'Skrill')
            ->call('save')
            ->assertSet('offerFirstBet', false)
            ->call('create')
            ->set('name', 'Unibet')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('offerFirstBet', true)
            ->assertSee(['Bookmaker added', 'Record your first bet']);

        $page->call('create')
            ->set('name', 'Bet365')
            ->call('save')
            ->assertSet('offerFirstBet', false);
    }

    public function test_saving_the_currency_or_time_zone_in_settings_ticks_step_one(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(BaseCurrency::class)
            ->set('timezone', 'Europe/Oslo')
            ->call('updateTimezone')
            ->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->preferences_confirmed_at);

        $other = User::factory()->create();
        $this->actingAs($other);

        Livewire::test(BaseCurrency::class)
            ->set('base_currency', 'NOK')
            ->call('updateBaseCurrency')
            ->assertHasNoErrors();

        $this->assertNotNull($other->refresh()->preferences_confirmed_at);
    }
}
