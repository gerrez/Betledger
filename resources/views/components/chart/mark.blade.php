{{-- A mark on a chart's line: a triangle that points up or down, so it doesn't need a colour to tell the two apart. --}}
@props(['isUp'])

<svg width="11" height="10" viewBox="0 0 11 10" aria-hidden="true" {{ $attributes->class('shrink-0 overflow-visible fill-ink stroke-surface') }}>
    <path d="{{ $isUp ? 'M5.5 0 L11 10 H0 Z' : 'M5.5 10 L11 0 H0 Z' }}" stroke-width="1.5" paint-order="stroke" />
</svg>
