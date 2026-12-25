<?php

namespace App\Livewire\Settings;

use App\Domain\Currency;
use App\Domain\LocalTime;
use App\Livewire\Concerns\RechecksInvalidFields;
use App\Livewire\Concerns\ValidatesPreferences;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * The currency and time zone section of Settings → Preferences: two forms, each with its
 * own Save button. The base currency is locked once the user has bets; the time zone can
 * always change. Saving either counts as the first step of the Home setup card.
 */
class BaseCurrency extends Component
{
    use RechecksInvalidFields;
    use ValidatesPreferences;

    public string $base_currency = '';

    public string $timezone = '';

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

        $validated = $this->validate(Arr::only($this->rules(), 'base_currency'), $this->messages());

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
        $validated = $this->validate(Arr::only($this->rules(), 'timezone'), $this->messages());

        $user = Auth::user();
        $user->timezone = $validated['timezone'];
        $user->save();
        $user->confirmPreferences();

        $this->dispatch('timezone-updated');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'base_currency' => $this->currencyRules(Auth::user()),
            ...$this->timezoneValidation('timezone')[0],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return $this->timezoneValidation('timezone')[1];
    }

    public function render(): View
    {
        return view('livewire.settings.base-currency', [
            'currencies' => Currency::cases(),
            'canChange' => Auth::user()->canChangeBaseCurrency(),
            'timezones' => LocalTime::options(),
        ]);
    }
}
