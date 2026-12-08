<section id="profile" class="space-y-5">
    <flux:heading size="lg" level="2">Profile</flux:heading>

    <form wire:submit="updateProfileInformation" class="w-full space-y-6">
        <flux:input wire:model="name" label="{{ __('Name') }}" type="text" name="name" required autocomplete="name" />

        <div>
            <flux:input wire:model="email" label="{{ __('Email') }}" type="email" name="email" required autocomplete="email" />

            @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail &&! auth()->user()->hasVerifiedEmail())
                <div>
                    <p class="mt-2 text-sm">
                        {{ __('Your email address is unverified.') }}

                        <button
                            wire:click.prevent="resendVerificationNotification"
                            class="rounded-md text-sm text-accent-content underline"
                        >
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 text-sm font-medium text-profit">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" class="w-full">{{ __('Save') }}</flux:button>
            </div>

            <x-action-message class="me-3" on="profile-updated">
                {{ __('Saved.') }}
            </x-action-message>
        </div>
    </form>
</section>
