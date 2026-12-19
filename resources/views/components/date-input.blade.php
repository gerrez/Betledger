@props([
    'format',
    'min' => null,
    'max' => null,
])

{{--
    A date typed as text in the user's format (8.15), since `type="date"` shows the
    browser's format. app.js fills in the separators as you type and the calendar button
    opens the browser's own picker, whose choice is written back in the same format.
    Pass wire:model, label and the input's other attributes as to `flux:input`. `min` and `max`
    (ISO dates) limit the calendar only: the rules on the server limit what is typed.
--}}
<div class="relative" data-date-field>
    <flux:input
        {{ $attributes }}
        inputmode="numeric"
        autocomplete="off"
        maxlength="10"
        placeholder="{{ $format->value }}"
        data-date-input="{{ $format->value }}"
    >
        <x-slot name="iconTrailing">
            <flux:button type="button" size="sm" variant="subtle" icon="calendar" class="-me-1" aria-label="Pick a date" data-date-picker />
        </x-slot>
    </flux:input>

    <input type="date" tabindex="-1" aria-hidden="true" min="{{ $min }}" max="{{ $max }}" class="pointer-events-none absolute end-0 bottom-0 size-px opacity-0" data-date-picker-input>
</div>
