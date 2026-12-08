@props([
    'side' => false,
])

{{--
    The settings pages, grouped. As a list (the /settings page, which phones and tablets
    use) it also has Bookmakers, Bankroll, Lists and Log out, which the sidebar has on
    desktop. As the side menu (beside each settings page on desktop) it has only the
    settings pages.
--}}
<nav aria-label="Settings" {{ $attributes->class($side ? 'flex flex-col gap-4' : 'flex flex-col gap-6') }}>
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

    @unless ($side)
        <x-settings.menu-group heading="Money and lists" class="lg:hidden">
            <x-settings.menu-item :href="route('bookmakers.index')">Bookmakers</x-settings.menu-item>
            <x-settings.menu-item :href="route('bankroll.index')">Bankroll</x-settings.menu-item>
            <x-settings.menu-item :href="route('lists.index')">Lists</x-settings.menu-item>
        </x-settings.menu-group>

        <x-settings.menu-group class="lg:hidden">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-settings.menu-item>Log out</x-settings.menu-item>
            </form>
        </x-settings.menu-group>
    @endunless
</nav>
