@props([
    'heading' => null,
])

<div {{ $attributes }}>
    @if ($heading)
        <h2 class="px-4 pb-1.5 text-[13px] font-medium text-muted lg:px-3">{{ $heading }}</h2>
    @endif

    {{-- A card of rows on phones; plain links in the side menu on desktop. --}}
    <div class="overflow-hidden rounded-2xl border border-line bg-surface max-lg:divide-y max-lg:divide-line lg:flex lg:flex-col lg:gap-0.5 lg:overflow-visible lg:rounded-none lg:border-0 lg:bg-transparent">
        {{ $slot }}
    </div>
</div>
