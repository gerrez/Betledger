@props([
    'heading',
    'subheading' => null,
])

{{-- One section of a settings page; the page spaces its sections. --}}
<section {{ $attributes->class('space-y-5') }}>
    <div>
        <flux:heading size="lg" level="2">{{ $heading }}</flux:heading>

        @if ($subheading)
            <flux:subheading>{{ $subheading }}</flux:subheading>
        @endif
    </div>

    {{ $slot }}
</section>
