<?php

namespace App\Console\Commands;

use App\Domain\LocalTime;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * BetLedger is private (6.12): there is no registration page, so the owner creates each
 * account here. The password is asked for, not passed, so it stays out of the shell history.
 */
class CreateUser extends Command
{
    /**
     * @var string
     */
    protected $signature = 'user:create
        {email : The address the user signs in with}
        {name : The name shown in the app}
        {--timezone=UTC : The user\'s IANA time zone, e.g. Europe/Copenhagen}';

    /**
     * @var string
     */
    protected $description = 'Create a user account (the app has no registration page)';

    public function handle(): int
    {
        $input = [
            'email' => $this->argument('email'),
            'name' => $this->argument('name'),
            'timezone' => $this->option('timezone'),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Password again'),
        ];

        $validator = Validator::make($input, [
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', Rule::in(LocalTime::identifiers())],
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
            'email_verified_at' => now(),
        ])->save();

        $this->info("Created {$user->email}. They can sign in now.");

        return self::SUCCESS;
    }
}
