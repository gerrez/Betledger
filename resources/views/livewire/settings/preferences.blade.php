<x-settings.layout heading="Preferences" subheading="Your currency, time zone and how the app looks.">
    <livewire:settings.base-currency />

    <section id="appearance" class="mt-10 space-y-5">
        <div>
            <flux:heading size="lg" level="2">Appearance</flux:heading>
            <flux:subheading>Light, dark, or the same as your device. Kept in this browser.</flux:subheading>
        </div>

        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" aria-label="Appearance">
            <flux:radio value="light" icon="sun">Light</flux:radio>
            <flux:radio value="dark" icon="moon">Dark</flux:radio>
            <flux:radio value="system" icon="computer-desktop">System</flux:radio>
        </flux:radio.group>
    </section>
</x-settings.layout>
