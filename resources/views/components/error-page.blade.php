@props([
    'title',
    'message',
    'lookUpUser' => true,
])

{{--
    The 403, 404 and 500 pages (8.12). A signed-in user gets the app layout and a way back
    to Bets; anyone else gets the sign-in layout and a link to log in. The 500 page passes
    `look-up-user` false: it only uses a user the request already loaded, so it never
    queries the database, which may be what failed.
--}}
@if ($lookUpUser ? auth()->check() : auth()->hasUser())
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
