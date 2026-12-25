{{-- Below 1024 px: back to the page that leads to this one, where the sidebar doesn't show it. --}}
@props(['href', 'label'])

<a
    href="{{ $href }}"
    wire:navigate
    class="-ms-1.5 mb-1 inline-flex h-11 items-center gap-0.5 pe-2 text-[15px] font-medium text-accent-content hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:hidden"
>
    <flux:icon.chevron-left variant="mini" />
    <span><span class="sr-only">Back to </span>{{ $label }}</span>
</a>
