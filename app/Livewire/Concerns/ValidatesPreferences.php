<?php

namespace App\Livewire\Concerns;

use App\Domain\Currency;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The validation of a base currency and time zone, shared by Settings → Preferences and
 * the first step of the Home setup card (8.8).
 */
trait ValidatesPreferences
{
    /**
     * A base currency the user may choose: any supported one while they have no bets,
     * otherwise only the one they have.
     *
     * @return list<mixed>
     */
    protected function currencyRules(User $user): array
    {
        return [
            'required',
            Rule::enum(Currency::class),
            function (string $attribute, string $value, Closure $fail) use ($user): void {
                if ($value !== $user->base_currency->value && ! $user->canChangeBaseCurrency()) {
                    $fail('The base currency can’t be changed once you have recorded bets.');
                }
            },
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function timezoneRules(): array
    {
        return ['timezone' => ['required', 'string', 'timezone:all']];
    }

    /**
     * @return array<string, string>
     */
    protected function timezoneMessages(): array
    {
        return [
            'timezone.required' => 'Choose a time zone.',
            'timezone.timezone' => 'Choose a time zone from the list.',
        ];
    }
}
