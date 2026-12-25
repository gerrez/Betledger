{{-- One bar of Bars in its column (a `relative` box as high as the plot), with its value as `label` at its end if given. `tone` is its colour: "count" for a neutral one, "marked" for the one to point out. --}}
@props(['bar', 'label' => null, 'faded' => false])

<span
    style="top: {{ $bar['top'] }}; height: {{ $bar['height'] }}"
    @class([
        'absolute left-1/2 min-h-0.5 w-3/5 max-w-6 -translate-x-1/2',
        'bg-profit-fill' => $bar['tone'] === 'profit',
        'bg-loss-fill' => in_array($bar['tone'], ['loss', 'marked'], true),
        'bg-zinc-400' => in_array($bar['tone'], ['even', 'count'], true),
        'rounded-t' => ! $bar['isDown'] && $bar['tone'] !== 'even' && ! $bar['isClipped'],
        'rounded-b' => $bar['isDown'] && ! $bar['isClipped'],
        'opacity-40' => $faded,
    ])
></span>

@if ($label !== null)
    <span @class([
        'absolute left-1/2 -translate-x-1/2 text-[11px] leading-4 font-semibold whitespace-nowrap text-ink',
        'bottom-full' => ! $bar['isDown'],
        'top-full' => $bar['isDown'],
    ])>{{ $label }}</span>
@endif
