{{-- The "Settled" date and time (6.18), bound to `settled_date` and `settled_time` of a component using `TypesSettledAt`. `required` on the edit form; optional when settling. --}}
@props([
    'format',
    'required' => false,
])

<div {{ $attributes->class('grid grid-cols-[minmax(0,1fr)_7rem] items-start gap-3') }}>
    <x-date-input wire:model="settled_date" label="Settled" :format="$format" :required="$required" />

    <flux:input
        wire:model="settled_time"
        label="Time"
        aria-label="Time settled (24-hour)"
        inputmode="numeric"
        autocomplete="off"
        maxlength="5"
        placeholder="HH:MM"
        data-time-input
        :required="$required"
    />
</div>
