{{-- The button that opens a filters sheet (the modal named by `sheet`), with the number of filters in use (bets list and Statistics). --}}
@props(['sheet', 'count'])

<flux:modal.trigger :name="$sheet">
    <button
        type="button"
        {{ $attributes->class('flex h-11 shrink-0 items-center gap-2 rounded-full border border-line bg-surface px-4 text-sm font-medium text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:h-10') }}
    >
        <flux:icon.adjustments-horizontal variant="mini" />
        Filters{{ $count === 0 ? '' : ' · '.$count }}
    </button>
</flux:modal.trigger>
