<?php

namespace App\Livewire\Concerns;

use Illuminate\Validation\Rules\Password;

/**
 * A new password typed twice, shared by the reset password page and Settings. A
 * mismatch shows under the confirm field (8.10).
 */
trait ValidatesNewPassword
{
    use RechecksInvalidFields;

    /**
     * @return array<string, list<mixed>>
     */
    protected function newPasswordRules(): array
    {
        return [
            'password' => ['required', 'string', Password::defaults()],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function newPasswordMessages(): array
    {
        return [
            'password.required' => 'Choose a new password.',
            'password.min' => 'Use at least :min characters.',
            'password_confirmation.required' => 'Type the new password again.',
            'password_confirmation.same' => 'The confirmation doesn’t match the new password.',
        ];
    }

    /**
     * @return list<string>
     */
    protected function fieldsToRecheck(string $name): array
    {
        return $name === 'password' ? ['password', 'password_confirmation'] : [$name];
    }
}
