<x-settings.section id="date-format" heading="Date format" subheading="How dates are shown and typed. Dates written out, like “14 Oct”, stay as they are.">
    <form wire:submit="updateDateFormat" novalidate class="w-full space-y-6">
        <flux:radio.group wire:model="date_format" aria-label="Date format">
            @foreach ($formats as $format)
                <flux:radio :value="$format['value']" :label="$format['value']" :description="'Today: '.$format['example']" />
            @endforeach
        </flux:radio.group>

        <flux:error name="date_format" />

        <div class="flex items-center gap-4">
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>

            <x-action-message class="me-3" on="date-format-updated">
                {{ __('Saved.') }}
            </x-action-message>
        </div>
    </form>
</x-settings.section>
