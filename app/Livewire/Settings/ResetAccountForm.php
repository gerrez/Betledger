<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\RechecksInvalidFields;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Deletes all of the user's bets for good (with their selections and tags, recently
 * deleted bets included) and keeps the account,
 * bookmakers, lists, bankroll transactions and settings.
 */
class ResetAccountForm extends Component
{
    use RechecksInvalidFields;

    public string $password = '';

    public function resetAccount(): void
    {
        $this->validate($this->rules(), $this->messages());

        $user = $this->user();

        // Deleted bets go too, for good. Selections, their teams and the bet's tags go with
        // them (cascading foreign keys).
        DB::transaction(fn () => $user->bets()->withTrashed()->forceDelete());

        $this->reset('password');

        Flux::modal('confirm-account-reset')->close();

        $this->dispatch('account-reset');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return ['password' => ['required', 'string', 'current_password']];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['password.required' => 'Enter your password.'];
    }

    public function render(): View
    {
        return view('livewire.settings.reset-account-form', [
            'betCount' => $this->user()->bets()->withTrashed()->count(),
            'deletedCount' => $this->user()->bets()->onlyTrashed()->count(),
        ]);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
