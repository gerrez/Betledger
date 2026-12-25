{{-- A row of bars over the gridlines of its `ticks`, described by `label`, inside an <x-chart.plot columns>. The slot has a `relative flex-1` box per column, with an <x-chart.bar> or empty. --}}
@props(['ticks', 'height', 'label'])

<div style="height: {{ $height }}px" {{ $attributes->class('relative') }}>
    <svg width="100%" height="{{ $height }}" viewBox="0 0 1000 {{ $height }}" preserveAspectRatio="none" role="img" aria-label="{{ $label }}" class="absolute inset-0 overflow-visible">
        <x-chart.gridlines :ticks="$ticks" />
    </svg>

    <div aria-hidden="true" class="absolute inset-0 flex">
        {{ $slot }}
    </div>
</div>
