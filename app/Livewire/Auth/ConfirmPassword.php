<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\RechecksInvalidFields;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.auth')]
class ConfirmPassword extends Component
{
    use RechecksInvalidFields;

    public string $password = '';

    /**
     * Confirm the current user's password.
     */
    public function confirmPassword(): void
    {
        $this->validate($this->rules(), $this->messages());

        if (! Auth::guard('web')->validate([
            'email' => Auth::user()->email,
            'password' => $this->password,
        ])) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        session(['auth.password_confirmed_at' => time()]);

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return ['password' => ['required', 'string']];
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
        return view('livewire.auth.confirm-password');
    }
}
