<?php

namespace App\Livewire\Settings;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings → Preferences: currency and time zone, and the date format (their own
 * components and forms), and the light or dark appearance, which is kept in the browser.
 */
#[Title('Preferences')]
class Preferences extends Component
{
    public function render(): View
    {
        return view('livewire.settings.preferences');
    }
}
