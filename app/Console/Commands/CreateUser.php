<?php

namespace App\Console\Commands;

use App\Domain\Currency;
use App\Domain\LocalTime;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * BetLedger is private (6.12): there is no registration page, so the owner creates each
 * account here. The password is typed at a prompt (or generated and shown when there is no
 * terminal), never passed as an argument, so it stays out of the shell history.
 */
class CreateUser extends Command
{
    /**
     * @var string
     */
    protected $signature = 'user:create
        {email : The address the user signs in with}
        {name : The name shown in the app}
        {--timezone=UTC : The user\'s IANA time zone, e.g. Europe/Copenhagen}
        {--currency=EUR : The user\'s base currency, e.g. DKK (they can still change it until their first bet)}';

    /**
     * @var string
     */
    protected $description = 'Create a user account (the app has no registration page)';

    public function handle(): int
    {
        // Without a terminal (a host's command runner, --no-interaction) nothing can be
        // typed, so a password is generated and shown once; the user changes it in Settings.
        $generatedPassword = $this->input->isInteractive() ? null : Str::password(20);
        $password = $generatedPassword ?? $this->secret('Password');

        $input = [
            'email' => $this->argument('email'),
            'name' => $this->argument('name'),
            'timezone' => $this->option('timezone'),
            'currency' => $this->option('currency'),
            'password' => $password,
            'password_confirmation' => $generatedPassword ?? $this->secret('Password again'),
        ];

        $validator = Validator::make($input, [
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', Rule::in(LocalTime::identifiers())],
            'currency' => ['required', Rule::enum(Currency::class)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User;
        // The owner vouches for the address, so the account counts as verified.
        $user->forceFill([
            ...$validator->safe()->only(['email', 'name', 'timezone', 'password']),
            'base_currency' => Currency::from($validator->safe()->string('currency')->value()),
            'email_verified_at' => now(),
        ])->save();

        $this->info("Created {$user->email}. They can sign in now.");

        if ($generatedPassword !== null) {
            $this->line("Password: {$generatedPassword}");
        }

        return self::SUCCESS;
    }
}
