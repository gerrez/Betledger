{{-- Buttons to choose what a chart shows: `options` are the labels by the value they give the component's `property`, `selected` is the value shown now, and `label` names the group. --}}
@props(['label', 'property', 'options', 'selected'])

<div role="group" aria-label="{{ $label }}" {{ $attributes->class('flex gap-1 self-start rounded-full bg-line p-1') }}>
    @foreach ($options as $value => $text)
        <button
            type="button"
            wire:key="{{ $property }}-{{ $value }}"
            wire:click="$set('{{ $property }}', '{{ $value }}')"
            aria-pressed="{{ (string) $value === (string) $selected ? 'true' : 'false' }}"
            @class([
                'h-11 min-w-16 rounded-full px-3 text-[13px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:h-9',
                'bg-surface font-semibold text-ink shadow-sm' => (string) $value === (string) $selected,
                'font-medium text-muted hover:text-ink' => (string) $value !== (string) $selected,
            ])
        >{{ $text }}</button>
    @endforeach
</div>
