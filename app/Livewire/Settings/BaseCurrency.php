<?php

namespace App\Livewire\Settings;

use App\Domain\Currency;
use App\Domain\LocalTime;
use App\Models\User;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * The currency and time zone section of Settings → Preferences: two forms, each with its
 * own Save button. The base currency is locked once the user has bets; the time zone can
 * always change. Saving either counts as the first step of the Home setup card.
 */
class BaseCurrency extends Component
{
    public string $base_currency = '';

    public string $timezone = '';

    /**
     * The rules for a base currency the user may choose: any supported one while they have
     * no bets, otherwise only the one they have.
     *
     * @return list<mixed>
     */
    public static function currencyRules(User $user): array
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
     * @return list<string>
     */
    public static function timezoneRules(): array
    {
        return ['required', 'string', 'timezone:all'];
    }

    /**
     * The messages for timezoneRules() on the given field.
     *
     * @return array<string, string>
     */
    public static function timezoneMessages(string $field): array
    {
        return [
            "{$field}.required" => 'Choose a time zone.',
            'timezone' => 'Choose a time zone from the list.',
        ];
    }

    /**
     * The time zones to choose from, labelled with spaces for underscores.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function timezoneOptions(): array
    {
        return array_map(fn (string $timezone): array => ['value' => $timezone, 'label' => LocalTime::label($timezone)], LocalTime::identifiers());
    }

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->base_currency = $user->base_currency->value;
        $this->timezone = $user->timezone;
    }

    /**
     * Change the currency that statistics are shown in.
     */
    public function updateBaseCurrency(): void
    {
        $user = Auth::user();

        $validated = $this->validate(['base_currency' => self::currencyRules($user)]);

        $user->changeBaseCurrency(Currency::from($validated['base_currency']));
        $user->confirmPreferences();

        $this->dispatch('base-currency-updated');
    }

    /**
     * Change the time zone that times are entered, shown and grouped into days in.
     * Stored times are instants and don't move.
     */
    public function updateTimezone(): void
    {
        $validated = $this->validate(
            ['timezone' => self::timezoneRules()],
            self::timezoneMessages('timezone'),
        );

        $user = Auth::user();
        $user->timezone = $validated['timezone'];
        $user->save();
        $user->confirmPreferences();

        $this->dispatch('timezone-updated');
    }

    public function render(): View
    {
        return view('livewire.settings.base-currency', [
            'currencies' => Currency::cases(),
            'canChange' => Auth::user()->canChangeBaseCurrency(),
            'timezones' => self::timezoneOptions(),
        ]);
    }
}
