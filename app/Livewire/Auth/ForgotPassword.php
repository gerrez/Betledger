<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\RechecksInvalidFields;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.auth')]
class ForgotPassword extends Component
{
    use RechecksInvalidFields;

    public string $email = '';

    /**
     * Send a password reset link to the provided email address.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate($this->rules(), $this->messages());

        Password::sendResetLink($this->only('email'));

        session()->flash('status', __('A reset link will be sent if the account exists.'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return ['email' => ['required', 'string', 'email']];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a full email address, like name@example.com.',
        ];
    }

    public function render(): View
    {
        return view('livewire.auth.forgot-password');
    }
}
