{{-- A card with one chart (or charts that share their columns) on the Charts page. --}}
@props(['title', 'caption' => null])

<section {{ $attributes->class('flex min-w-0 flex-col gap-3.5 rounded-[20px] border border-line bg-surface p-5') }}>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-[17px] font-semibold">{{ $title }}</h3>

        @if ($caption !== null)
            <span class="text-[13px] text-muted">{{ $caption }}</span>
        @endif
    </div>

    {{ $slot }}
</section>
