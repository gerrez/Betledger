<?php

namespace App\Livewire\Settings;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings on phones and tablets: the grouped list of settings pages, each of which opens
 * on its own with "‹ Settings" back to here. Desktop shows the same list beside every settings page.
 */
#[Title('Settings')]
class Index extends Component
{
    public function render(): View
    {
        return view('livewire.settings.index');
    }
}
