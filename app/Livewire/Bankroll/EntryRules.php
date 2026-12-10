<?php

namespace App\Livewire\Bankroll;

use App\Domain\Money;
use App\Models\User;
use Closure;

/**
 * The validation rules deposits, withdrawals and transfers share (see "Transactions"
 * under "Bankroll" in docs/spec.md): an amount with the same limits as a stake, a date
 * that isn't after today in the user's time zone, and an optional note.
 */
final class EntryRules
{
    /**
     * @return list<mixed>
     */
    public static function amount(): array
    {
        return [
            'required',
            'string',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! Money::isValidStake($value)) {
                    $fail('Enter the amount as a number above 0, like 100 or 100.50.');
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public static function occurredOn(User $user): array
    {
        return ['required', 'date_format:Y-m-d', 'before_or_equal:'.$user->localTime()->today()->toDateString()];
    }

    /**
     * @return list<string>
     */
    public static function note(): array
    {
        return ['nullable', 'string', 'max:255'];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'occurred_on.required' => 'Enter the date.',
            'occurred_on.date_format' => 'Enter the date as a calendar date.',
            'occurred_on.before_or_equal' => 'The date can’t be in the future.',
            'note.max' => 'Keep the note to 255 characters.',
        ];
    }
}
