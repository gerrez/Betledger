{{-- The labels of a ValueAxis's ticks, each centred on its gridline, beside a plot of the same height. --}}
@props(['ticks'])

<div aria-hidden="true" {{ $attributes->class('flex flex-col justify-between text-right text-xs text-muted') }}>
    @foreach ($ticks as $tick)
        <span wire:key="tick-{{ $loop->index }}" class="flex h-0 items-center justify-end">{{ $tick['value'] }}</span>
    @endforeach
</div>
