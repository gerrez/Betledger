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
                $problem = is_string($value) ? Money::amountProblem($value) : 'Enter the amount as a number, like 100 or 100.50.';

                if ($problem !== null) {
                    $fail($problem);
                }
            },
        ];
    }

    /**
     * A date typed in the user's format (8.15), that isn't after today in their time zone.
     *
     * @return list<mixed>
     */
    public static function occurredOn(User $user): array
    {
        $dateFormat = $user->date_format;
        $today = $user->localTime()->today();

        return [
            'required',
            function (string $attribute, mixed $value, Closure $fail) use ($dateFormat, $today): void {
                $date = is_string($value) ? $dateFormat->parse($value) : null;

                if ($date === null) {
                    $fail("Enter a real date, like {$dateFormat->format($today)}.");
                } elseif ($date > $today->toDateString()) {
                    $fail('The date can’t be in the future.');
                }
            },
        ];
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
            'note.max' => 'Keep the note to 255 characters.',
        ];
    }
}
