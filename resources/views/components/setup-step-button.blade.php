{{-- The button an empty state shows: the first setup step that isn't done (App\Domain\Setup\SetupStep, 8.8), or New bet once there is none. --}}
@props(['step', 'primary' => true])

@switch($step)
    @case(\App\Domain\Setup\SetupStep::Preferences)
        <flux:button :href="route('dashboard')" wire:navigate :variant="$primary ? 'primary' : 'filled'" {{ $attributes }}>Set up BetLedger</flux:button>
        @break

    @case(\App\Domain\Setup\SetupStep::Bookmaker)
        <flux:button :href="route('accounts.index', ['new' => 'bookmaker'])" wire:navigate :variant="$primary ? 'primary' : 'filled'" icon="plus" {{ $attributes }}>Add a bookmaker</flux:button>
        @break

    @default
        <flux:button :href="route('bets.create')" wire:navigate :variant="$primary ? 'primary' : 'filled'" icon="plus" {{ $attributes }}>New bet</flux:button>
@endswitch
