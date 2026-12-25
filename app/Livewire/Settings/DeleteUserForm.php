<?php

namespace App\Livewire\Settings;

use App\Domain\Account\DeleteAccount;
use App\Livewire\Actions\Logout;
use App\Livewire\Concerns\RechecksInvalidFields;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class DeleteUserForm extends Component
{
    use RechecksInvalidFields;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout, DeleteAccount $deleteAccount): void
    {
        $this->validate($this->rules(), $this->messages());

        $deleteAccount->handle(tap(Auth::user(), $logout(...)));

        $this->redirect('/', navigate: true);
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
        return view('livewire.settings.delete-user-form');
    }
}
