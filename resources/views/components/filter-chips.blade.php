{{-- The filters in use as chips, each with a button that calls the component's removeFilter() (bets list and Statistics). --}}
@props(['chips'])

<ul aria-label="Active filters" {{ $attributes->class('flex shrink-0 gap-2 lg:flex-wrap') }}>
    @foreach ($chips as $chip)
        <li wire:key="chip-{{ $chip['filter'] }}" class="flex h-11 shrink-0 items-center gap-1 rounded-full bg-accent-soft pr-1.5 pl-4 text-sm font-medium whitespace-nowrap text-accent-soft-content lg:h-10">
            <span class="max-w-80 truncate">{{ $chip['label'] }}</span>
            <button
                type="button"
                wire:click="removeFilter('{{ $chip['filter'] }}')"
                aria-label="Remove filter {{ $chip['label'] }}"
                class="relative flex size-7 shrink-0 items-center justify-center rounded-full after:absolute after:-inset-2 hover:bg-accent/15 focus-visible:outline-2 focus-visible:outline-accent"
            >
                <flux:icon.x-mark variant="micro" />
            </button>
        </li>
    @endforeach
</ul>
