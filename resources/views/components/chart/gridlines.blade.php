{{-- A line per ValueAxis tick, the one at 0 stronger; for inside an SVG whose view box has the ticks' height. --}}
@props(['ticks'])

@foreach ($ticks as $tick)
    <line
        wire:key="grid-{{ $loop->index }}"
        x1="0" y1="{{ $tick['y'] }}" x2="100%" y2="{{ $tick['y'] }}"
        vector-effect="non-scaling-stroke"
        @class(['stroke-zinc-300 dark:stroke-zinc-600' => $tick['isZero'], 'stroke-line' => ! $tick['isZero']])
    />
@endforeach
