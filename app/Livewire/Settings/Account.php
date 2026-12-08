<?php

namespace App\Livewire\Settings;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings → Account: the profile and password forms, and a danger zone with Reset
 * account and Delete account. Each section is its own component with its own form.
 */
#[Title('Account')]
class Account extends Component
{
    public function render(): View
    {
        return view('livewire.settings.account');
    }
}
