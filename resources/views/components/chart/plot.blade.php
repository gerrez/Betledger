{{--
    The drawing area of a chart, inside an <x-chart.picker>: hovering, tapping or dragging
    across it picks the nearest of its `count` points, the last at its right edge, or with
    `columns` the one of its equally wide columns.
--}}
@props(['count', 'columns' => false])

<div
    data-count="{{ $count }}"
    @if ($columns) data-columns @endif
    x-on:pointerdown="pick($event)"
    x-on:pointermove="pick($event)"
    x-on:pointerleave="if ($event.pointerType === 'mouse') active = null"
    {{ $attributes->class('relative') }}
>
    {{ $slot }}
</div>
