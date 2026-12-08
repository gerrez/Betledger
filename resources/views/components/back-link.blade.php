@props([
    'href',
])

{{-- "‹ Settings" above a page title: the way back up on phones, where there is no side menu. --}}
<a
    href="{{ $href }}"
    wire:navigate
    {{ $attributes->class('-ms-1.5 mb-1 inline-flex h-11 items-center gap-0.5 pe-2 text-[15px] font-medium text-accent-content hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent') }}
>
    <flux:icon.chevron-left variant="mini" />
    <span><span class="sr-only">Back to </span>{{ $slot }}</span>
</a>
