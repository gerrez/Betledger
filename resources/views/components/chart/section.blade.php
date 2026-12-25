{{-- A question on the Charts page with the cards that answer it: side by side where they fit, a lone card at full width. --}}
@props(['title'])

<section {{ $attributes->class('flex flex-col gap-3') }}>
    <h2 class="text-[19px] font-semibold tracking-tight">{{ $title }}</h2>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,20rem),1fr))] items-start gap-5">
        {{ $slot }}
    </div>
</section>
