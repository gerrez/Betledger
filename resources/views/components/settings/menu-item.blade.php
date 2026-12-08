@props([
    'href',
])

{{-- Livewire marks the link to the current page with data-current. --}}
<a
    href="{{ $href }}"
    wire:navigate
    {{ $attributes->class([
        'flex h-12 items-center justify-between gap-3 px-4 text-[15px] font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent',
        'lg:h-[38px] lg:rounded-[10px] lg:px-3 lg:text-muted lg:hover:text-ink',
        'lg:data-current:bg-accent-soft lg:data-current:font-semibold lg:data-current:text-accent-soft-content',
    ]) }}
>
    {{ $slot }}

    <flux:icon.chevron-right variant="mini" class="text-muted lg:hidden" />
</a>
