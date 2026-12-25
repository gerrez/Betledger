{{--
    The foot of a filters flyout (bets list, Statistics and Charts): "Clear filters" and
    "Show N bets", kept in view at the bottom of the sheet while the filters scroll. The
    negative margins cancel the sheet's padding.
--}}
@props(['hasFilters', 'matchCount'])

<div class="sticky -bottom-8 z-10 -mx-8 -mb-8 flex gap-2 border-t border-line bg-white px-8 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] dark:bg-zinc-800">
    @if ($hasFilters)
        <flux:button wire:click="clearFilters">Clear filters</flux:button>
    @endif

    <flux:spacer />

    <flux:modal.close>
        <flux:button variant="primary">Show {{ $matchCount }}</flux:button>
    </flux:modal.close>
</div>
