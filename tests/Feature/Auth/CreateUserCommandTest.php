<?php

namespace Tests\Feature\Auth;

use App\Domain\Currency;
use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The app is private (6.12): accounts are created with `php artisan user:create`.
 */
class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user_who_can_sign_in(): void
    {
        $this->createUser(['email' => 'new@example.com', 'name' => 'New User', '--timezone' => 'Europe/Copenhagen'])
            ->expectsOutput('Created new@example.com. They can sign in now.')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame('New User', $user->name);
        $this->assertSame('Europe/Copenhagen', $user->timezone);
        $this->assertSame(Currency::Eur, $user->base_currency);
        $this->assertTrue($user->hasVerifiedEmail());

        Livewire::test(Login::class)
            ->set('email', 'new@example.com')
            ->set('password', 'a-long-password')
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_time_zone_defaults_to_utc(): void
    {
        $this->createUser()->assertSuccessful();

        $this->assertSame('UTC', User::sole()->timezone);
    }

    public function test_without_a_terminal_it_generates_a_password_and_shows_it_once(): void
    {
        $this->artisan('user:create', ['email' => 'new@example.com', 'name' => 'New User', '--no-interaction' => true])
            ->expectsOutputToContain('Password: ')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_address_that_is_taken_is_refused(): void
    {
        User::factory()->create(['email' => 'new@example.com']);

        $this->createUser()
            ->expectsOutput('The email has already been taken.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_passwords_that_differ_are_refused(): void
    {
        $this->createUser(confirmation: 'another-password')
            ->expectsOutput('The password field confirmation does not match.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_unknown_time_zone_is_refused(): void
    {
        $this->createUser(['--timezone' => 'Mars/Olympus_Mons'])
            ->expectsOutput('The selected timezone is invalid.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_base_currency_can_be_chosen_and_still_needs_confirming_on_home(): void
    {
        $this->createUser(['--currency' => 'DKK'])->assertSuccessful();

        $user = User::sole();
        $this->assertSame(Currency::Dkk, $user->base_currency);
        $this->assertNull($user->preferences_confirmed_at);
    }

    public function test_an_unknown_currency_is_refused(): void
    {
        $this->createUser(['--currency' => 'XYZ'])
            ->expectsOutput('The selected currency is invalid.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    /**
     * Runs the command, typing the password and then the confirmation.
     *
     * @param  array<string, string>  $arguments
     */
    private function createUser(array $arguments = [], string $confirmation = 'a-long-password'): PendingCommand
    {
        $command = $this->artisan('user:create', $arguments + ['email' => 'new@example.com', 'name' => 'New User']);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command
            ->expectsQuestion('Password', 'a-long-password')
            ->expectsQuestion('Password again', $confirmation);
    }
}
