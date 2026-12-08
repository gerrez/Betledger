{{--
    The settings pages, grouped. Phones and tablets show it as the /settings page, with
    Bookmakers, Bankroll, Lists and Log out (the sidebar has those on desktop); desktop
    shows it beside every settings page.
--}}
<nav aria-label="Settings" {{ $attributes->class('flex flex-col gap-6 lg:gap-4') }}>
    <x-settings.menu-group>
        <x-settings.menu-item :href="route('settings.account')">Account</x-settings.menu-item>
        <x-settings.menu-item :href="route('settings.preferences')">Preferences</x-settings.menu-item>
    </x-settings.menu-group>

    <x-settings.menu-group heading="Your data">
        <x-settings.menu-item :href="route('settings.import')">Import</x-settings.menu-item>
        <x-settings.menu-item :href="route('settings.export')">Export</x-settings.menu-item>
        <x-settings.menu-item :href="route('settings.deleted-bets')">Deleted bets</x-settings.menu-item>
    </x-settings.menu-group>

    <x-settings.menu-group>
        <x-settings.menu-item :href="route('settings.api-tokens')">API tokens</x-settings.menu-item>
    </x-settings.menu-group>

    <x-settings.menu-group heading="Money and lists" class="lg:hidden">
        <x-settings.menu-item :href="route('bookmakers.index')">Bookmakers</x-settings.menu-item>
        <x-settings.menu-item :href="route('bankroll.index')">Bankroll</x-settings.menu-item>
        <x-settings.menu-item :href="route('lists.index')">Lists</x-settings.menu-item>
    </x-settings.menu-group>

    <x-settings.menu-group class="lg:hidden">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex h-12 w-full items-center px-4 text-start text-[15px] font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent">
                Log out
            </button>
        </form>
    </x-settings.menu-group>
</nav>
