<?php

namespace Tests\Feature;

use App\Livewire\Accounts\Index as Accounts;
use App\Livewire\Auth\ConfirmPassword;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Bankroll\Index as Bankroll;
use App\Livewire\Bets\Show;
use App\Livewire\Lists\Index as Lists;
use App\Livewire\Overview\SetupCard;
use App\Livewire\Settings\ApiTokens;
use App\Livewire\Settings\BaseCurrency;
use App\Livewire\Settings\DateFormatSetting;
use App\Livewire\Settings\DeleteUserForm;
use App\Livewire\Settings\Import;
use App\Livewire\Settings\Password;
use App\Livewire\Settings\Profile;
use App\Livewire\Settings\ResetAccountForm;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Consistent validation on the forms besides the bet form (8.10b): the app's own messages,
 * the first error scrolled into view, and errors checked again as fields change.
 */
class FormValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_livewire_form_turns_off_the_browsers_own_validation(): void
    {
        $forms = 0;

        foreach (File::allFiles(resource_path('views')) as $view) {
            preg_match_all('/<form\b[^>]*?wire:submit[^>]*?>/s', $view->getContents(), $matches);

            foreach ($matches[0] as $form) {
                $forms++;
                $this->assertStringContainsString('novalidate', $form, $view->getRelativePathname());
            }
        }

        $this->assertGreaterThan(15, $forms);
    }

    public function test_login_errors_are_the_apps_own_and_clear_as_the_fields_change(): void
    {
        RateLimiter::clear('nobody@example.com|127.0.0.1');

        Livewire::test(Login::class)
            ->call('login')
            ->assertSee('Enter your email address.')
            ->assertSee('Enter your password.')
            ->assertDispatched('scroll-to-first-error')
            ->set('email', 'nobody')
            ->assertSee('Enter a full email address, like name@example.com.')
            ->set('email', 'nobody@example.com')
            ->assertHasNoErrors('email')
            ->assertHasErrors('password')
            ->set('password', 'wrong-password')
            ->assertHasNoErrors()
            ->call('login')
            ->assertHasErrors('email')
            ->set('password', 'another-password')
            ->assertHasNoErrors();
    }

    public function test_forgot_password_and_confirm_password_use_the_apps_messages(): void
    {
        Livewire::test(ForgotPassword::class)
            ->call('sendPasswordResetLink')
            ->assertSee('Enter your email address.')
            ->assertDispatched('scroll-to-first-error')
            ->set('email', 'someone@example.com')
            ->assertHasNoErrors();

        $this->actingAs(User::factory()->create());

        Livewire::test(ConfirmPassword::class)
            ->call('confirmPassword')
            ->assertSee('Enter your password.')
            ->assertDispatched('scroll-to-first-error')
            ->set('password', 'password')
            ->assertHasNoErrors();
    }

    public function test_a_mismatched_confirmation_shows_under_the_confirm_field_when_resetting(): void
    {
        Livewire::test(ResetPassword::class, ['token' => 'token'])
            ->assertSee('At least 8 characters.')
            ->set('email', 'someone@example.com')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'other-password')
            ->call('resetPassword')
            ->assertHasErrors('password_confirmation')
            ->assertHasNoErrors('password')
            ->assertSee('The confirmation doesn’t match the new password.')
            ->assertDispatched('scroll-to-first-error')
            ->set('password', 'other-password')
            ->assertHasNoErrors();
    }

    public function test_changing_the_password_in_settings(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Password::class)
            ->assertSee('At least 8 characters.')
            ->call('updatePassword')
            ->assertSee('Enter your current password.')
            ->assertSee('Choose a new password.')
            ->assertSee('Type the new password again.')
            ->assertDispatched('scroll-to-first-error')
            ->set('password', 'short')
            ->assertSee('Use at least 8 characters.')
            ->set('password', 'long-enough')
            ->assertHasNoErrors('password')
            ->assertSee('Type the new password again.')
            ->set('password_confirmation', 'something-else')
            ->assertSee('The confirmation doesn’t match the new password.')
            ->set('password_confirmation', 'long-enough')
            ->assertHasNoErrors('password_confirmation')
            ->set('current_password', 'password')
            ->assertHasNoErrors();
    }

    public function test_the_profile_form(): void
    {
        $other = User::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(Profile::class)
            ->set('name', '')
            ->set('email', $other->email)
            ->call('updateProfileInformation')
            ->assertSee('Enter your name.')
            ->assertHasErrors('email')
            ->assertDispatched('scroll-to-first-error')
            ->set('name', 'Jo')
            ->set('email', 'jo@example.com')
            ->assertHasNoErrors();
    }

    public function test_deleting_and_resetting_the_account_ask_for_the_password(): void
    {
        $user = User::factory()->create();
        Bet::factory()->forBookmaker(Bookmaker::factory()->for($user)->create())->create();
        $this->actingAs($user);

        foreach ([DeleteUserForm::class => 'deleteUser', ResetAccountForm::class => 'resetAccount'] as $form => $action) {
            Livewire::test($form)
                ->call($action)
                ->assertSee('Enter your password.')
                ->assertDispatched('scroll-to-first-error')
                ->set('password', 'password')
                ->assertHasNoErrors();
        }

        $this->assertSame(1, $user->bets()->count());
    }

    public function test_the_api_token_and_preference_forms(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ApiTokens::class)
            ->call('createToken')
            ->assertSee('Name the token')
            ->assertDispatched('scroll-to-first-error')
            ->set('name', 'Spreadsheet')
            ->assertHasNoErrors();

        Livewire::test(BaseCurrency::class)
            ->set('timezone', '')
            ->call('updateTimezone')
            ->assertSee('Choose a time zone.')
            ->assertDispatched('scroll-to-first-error')
            ->set('timezone', 'Europe/Copenhagen')
            ->assertHasNoErrors();

        Livewire::test(SetupCard::class)
            ->set('timezone', '')
            ->call('confirmPreferences')
            ->assertSee('Choose a time zone.')
            ->assertDispatched('scroll-to-first-error')
            ->set('timezone', 'Europe/Copenhagen')
            ->assertHasNoErrors();

        Livewire::test(DateFormatSetting::class)
            ->set('date_format', 'nope')
            ->call('updateDateFormat')
            ->assertSee('Choose one of the date formats.')
            ->assertDispatched('scroll-to-first-error')
            ->set('date_format', 'yyyy-mm-dd')
            ->assertHasNoErrors();
    }

    public function test_the_account_form(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Accounts::class)
            ->call('create')
            ->set('currency', 'GBP')
            ->call('save')
            ->assertSee('Enter the name.')
            ->assertSee('Enter the exchange rate.')
            ->assertDispatched('scroll-to-first-error')
            ->set('name', 'Unibet')
            ->assertHasNoErrors('name')
            ->set('exchange_rate', '1,17')
            ->assertHasNoErrors();
    }

    public function test_changing_the_currency_drops_the_error_about_the_old_rate(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(Accounts::class)
            ->call('create')
            ->set('currency', 'GBP')
            ->set('exchange_rate', 'abc')
            ->call('save')
            ->assertHasErrors('exchange_rate')
            ->set('currency', $user->base_currency->value)
            ->assertHasNoErrors('exchange_rate');
    }

    public function test_the_transaction_form(): void
    {
        $user = User::factory()->create();
        $bookmaker = Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Bankroll::class)
            ->call('addTransaction', $bookmaker->id, '')
            ->set('occurred_on', '')
            ->call('save')
            ->assertSee('Choose deposit or withdrawal.')
            ->assertSee('Enter the amount.')
            ->assertSee('Enter the date.')
            ->assertDispatched('scroll-to-first-error')
            ->set('amount', '10.555')
            ->assertSee('The amount can have at most 2 decimals, like 100.50.')
            ->set('amount', '10,50')
            ->assertHasNoErrors('amount')
            ->set('type', 'deposit')
            ->assertHasNoErrors('type')
            ->set('occurred_on', $user->date_format->format(now()))
            ->assertHasNoErrors();
    }

    public function test_the_transfer_form(): void
    {
        $user = User::factory()->create();
        $from = Bookmaker::factory()->for($user)->create();
        $to = Bookmaker::factory()->for($user)->wallet()->create();
        $this->actingAs($user);

        Livewire::test(Bankroll::class)
            ->call('addTransfer', $from->id)
            ->call('saveTransfer')
            ->assertSee('Choose the account the money goes to.')
            ->assertSee('Enter the amount.')
            ->assertDispatched('scroll-to-first-error')
            ->set('transfer.to_id', (string) $from->id)
            ->assertSee('Choose another account than the one the money comes from.')
            ->set('transfer.to_id', (string) $to->id)
            ->assertHasNoErrors('transfer.to_id')
            ->set('transfer.amount_out', '0')
            ->assertSee('The amount must be above 0.')
            ->set('transfer.amount_out', '25')
            ->assertHasNoErrors();
    }

    public function test_the_rename_form(): void
    {
        $user = User::factory()->create();
        $sport = Sport::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Lists::class)
            ->call('rename', $sport->id)
            ->set('name', ' ')
            ->call('save')
            ->assertSee('Enter the name.')
            ->assertDispatched('scroll-to-first-error')
            ->set('name', 'Handball')
            ->assertHasNoErrors();

        $this->assertSame($sport->name, $sport->fresh()?->name);
    }

    public function test_the_cash_out_forms_on_the_bet_page(): void
    {
        $user = User::factory()->create();
        $bet = Bet::factory()->forBookmaker(Bookmaker::factory()->for($user)->create())->single()->create(['stake' => 10000]);
        $this->actingAs($user);

        Livewire::test(Show::class, ['bet' => $bet])
            ->call('editCashOut')
            ->call('saveCashOut')
            ->assertSee('Enter the amount the bookmaker paid for the cash out.')
            ->assertDispatched('scroll-to-first-error')
            ->set('cashOutAmount', '10.555')
            ->assertSee('The amount paid can have at most 2 decimals, like 42.50.')
            ->set('cashOutAmount', '42,50')
            ->assertHasNoErrors();

        Livewire::test(Show::class, ['bet' => $bet])
            ->call('editPartialCashOut')
            ->set('remainingStake', '100')
            ->call('savePartialCashOut')
            ->assertSee('Enter the amount the bookmaker paid for the part you cashed out.')
            ->assertSee('The stake still on must be below 100.00.')
            ->assertDispatched('scroll-to-first-error')
            ->set('remainingStake', '0')
            ->assertSee('The stake must be above 0.')
            ->set('remainingStake', '50')
            ->assertHasNoErrors('remainingStake')
            ->set('partialAmount', '40')
            ->assertHasNoErrors();

        $this->assertNull($bet->fresh()?->payout);
    }

    public function test_the_payout_and_closing_odds_forms_on_the_bet_page(): void
    {
        $user = User::factory()->create();
        $bet = Bet::factory()->forBookmaker(Bookmaker::factory()->for($user)->create())->single()->settled()->create();
        $this->actingAs($user);

        Livewire::test(Show::class, ['bet' => $bet])
            ->call('editPayout')
            ->set('payout', '')
            ->call('savePayout')
            ->assertSee('Enter the amount the bookmaker paid.')
            ->assertDispatched('scroll-to-first-error')
            ->set('payout', 'abc')
            ->assertSee('Enter the amount paid as a number, like 389.50.')
            ->set('payout', '0')
            ->assertHasNoErrors();

        Livewire::test(Show::class, ['bet' => $bet])
            ->call('editClosingOdds', $bet->selections()->sole()->id)
            ->set('closingOdds', '1')
            ->call('saveClosingOdds')
            ->assertSee('Odds must be above 1, like 1.95.')
            ->assertDispatched('scroll-to-first-error')
            ->set('closingOdds', '1,95')
            ->assertHasNoErrors();
    }

    public function test_the_import_form_checks_the_file_again_for_the_other_format(): void
    {
        $user = User::factory()->create();
        Bookmaker::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Import::class)
            ->call('preview')
            ->assertSee('Choose the CSV file exported from Sportmarket.')
            ->assertDispatched('scroll-to-first-error')
            ->set('format', Import::BETLEDGER)
            ->assertSee('Choose the CSV file from Settings → Export.')
            ->set('file', UploadedFile::fake()->create('bets.txt', 1))
            ->assertSee('Choose a CSV file.')
            ->set('file', UploadedFile::fake()->create('bets.csv', 1))
            ->assertHasNoErrors('file');
    }
}
