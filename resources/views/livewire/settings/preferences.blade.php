<x-settings.layout heading="Preferences" subheading="Your currency, time zone, date format and how the app looks.">
    <div class="space-y-10">
        <livewire:settings.base-currency />

        <livewire:settings.date-format-setting />

        <x-settings.section id="appearance" heading="Appearance" subheading="Light, dark, or the same as your device. Kept in this browser.">
            <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" aria-label="Appearance">
                <flux:radio value="light" icon="sun">Light</flux:radio>
                <flux:radio value="dark" icon="moon">Dark</flux:radio>
                <flux:radio value="system" icon="computer-desktop">System</flux:radio>
            </flux:radio.group>
        </x-settings.section>
    </div>
</x-settings.layout>
