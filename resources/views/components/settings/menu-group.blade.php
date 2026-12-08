@aware([
    'side' => false,
])

@props([
    'heading' => null,
])

<div {{ $attributes }}>
    @if ($heading)
        <h2 @class(['pb-1.5 text-[13px] font-medium text-muted', 'px-3' => $side, 'px-4' => ! $side])>{{ $heading }}</h2>
    @endif

    {{-- A card of rows in the list; plain links in the side menu. --}}
    <div @class([
        'flex flex-col gap-0.5' => $side,
        'overflow-hidden rounded-2xl border border-line bg-surface divide-y divide-line' => ! $side,
    ])>
        {{ $slot }}
    </div>
</div>
