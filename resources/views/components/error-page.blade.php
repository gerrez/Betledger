@props([
    'title',
    'message',
])

{{--
    The 403, 404 and 500 pages (8.12). A signed-in user gets the app layout and a way back
    to Bets; anyone else gets the sign-in layout and a link to log in. `hasUser()` only
    looks at the user the request already loaded, so a 500 page never queries the
    database. A URL that matches no route skips the session, so it shows the guest
    version; Log in then takes a signed-in user home.
--}}
@if (auth()->hasUser())
    <x-layouts.app :title="$title">
        <section class="mx-auto mt-8 flex max-w-md flex-col items-center gap-2 rounded-[20px] border border-line bg-surface p-6 text-center lg:mt-16">
            <h1 class="text-xl font-semibold">{{ $title }}</h1>
            <p class="text-sm text-muted">{{ $message }}</p>
            <flux:button :href="route('bets.index')" variant="primary" class="mt-3">Back to your bets</flux:button>
        </section>
    </x-layouts.app>
@else
    <x-layouts.auth :title="$title">
        <x-auth-header :title="$title" :description="$message" />
        <flux:button :href="route('login')" variant="primary" class="w-full">Log in</flux:button>
    </x-layouts.auth>
@endif
