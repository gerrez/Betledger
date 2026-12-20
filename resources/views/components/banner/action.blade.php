{{-- A button (or, with href, a link) on <x-banner>: "Undo", "View". --}}
@props(['href' => null])

<{{ $href === null ? 'button' : 'a' }}
    @if ($href === null) type="button" @else href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class('flex h-11 shrink-0 items-center rounded-[10px] border border-ink/12 bg-surface px-3.5 text-sm font-medium text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent') }}
>{{ $slot }}</{{ $href === null ? 'button' : 'a' }}>
