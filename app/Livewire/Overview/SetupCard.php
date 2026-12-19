<?php

namespace App\Livewire\Overview;

use App\Domain\Currency;
use App\Domain\LocalTime;
use App\Domain\Setup\SetupProgress;
use App\Domain\Setup\SetupStep;
use App\Livewire\Settings\BaseCurrency;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * The 3-step setup card Home shows a new account (8.8): choose the base currency and time
 * zone (a form on the card), add a bookmaker, record the first bet. Home shows it until
 * there is a bookmaker and a bet.
 */
class SetupCard extends Component
{
    public string $currency = '';

    public string $timezone = '';

    public function mount(): void
    {
        $user = $this->user();

        $this->currency = $user->base_currency->value;
        $this->timezone = $user->timezone;
    }

    /**
     * Suggest the browser's time zone while the first step is open and the account still
     * has the default zone. Nothing is saved until the user confirms.
     */
    public function suggestTimezone(string $timezone): void
    {
        $suggestion = LocalTime::fromBrowser($timezone);

        if ($suggestion !== null && $this->timezone === 'UTC' && $this->user()->preferences_confirmed_at === null) {
            $this->timezone = $suggestion;
        }
    }

    /**
     * Save the base currency and time zone and tick the first step.
     */
    public function confirmPreferences(): void
    {
        $user = $this->user();

        $validated = $this->validate(
            ['currency' => BaseCurrency::currencyRules($user), 'timezone' => BaseCurrency::timezoneRules()],
            BaseCurrency::timezoneMessages('timezone'),
        );

        $user->changeBaseCurrency(Currency::from($validated['currency']));
        $user->timezone = $validated['timezone'];
        $user->save();
        $user->confirmPreferences();
    }

    public function render(): View
    {
        $user = $this->user();
        $progress = SetupProgress::of($user);
        $nextStep = $progress->nextStep();

        return view('livewire.overview.setup-card', [
            'steps' => array_map(fn (SetupStep $step): array => [
                'step' => $step,
                'done' => $progress->isDone($step),
                'current' => $step === $nextStep,
            ], SetupStep::cases()),
            'currencies' => Currency::cases(),
            'timezones' => BaseCurrency::timezoneOptions(),
            'preferencesSummary' => $user->base_currency->value.' · '.LocalTime::label($user->timezone),
            'canChangeCurrency' => $user->canChangeBaseCurrency(),
        ]);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
