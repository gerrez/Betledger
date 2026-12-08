@aware([
    'side' => false,
])

@props([
    'href' => null,
])

{{-- A link, or without an href a submit button. --}}
<{{ $href ? 'a' : 'button' }}
    @if ($href) href="{{ $href }}" wire:navigate @else type="submit" @endif
    @if ($side && $href === url()->current()) aria-current="page" @endif
    {{ $attributes->class([
        'flex items-center text-[15px] font-medium hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-accent',
        'h-[38px] rounded-[10px] px-3 text-muted hover:text-ink focus-visible:outline-offset-2 aria-[current=page]:bg-accent-soft aria-[current=page]:font-semibold aria-[current=page]:text-accent-soft-content' => $side,
        'h-12 w-full justify-between gap-3 px-4 text-start text-ink focus-visible:-outline-offset-2' => ! $side,
    ]) }}
>
    {{ $slot }}

    @if ($href && ! $side)
        <flux:icon.chevron-right variant="mini" class="text-muted" />
    @endif
</{{ $href ? 'a' : 'button' }}>
