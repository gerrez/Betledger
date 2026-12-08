<x-settings.layout heading="Account" subheading="Your name, email and password, and resetting or deleting your account.">
    <livewire:settings.profile />

    <livewire:settings.password />

    <section id="danger-zone" class="mt-12 rounded-2xl border border-loss/40 p-5">
        <h2 class="text-lg font-semibold text-loss">Danger zone</h2>

        <livewire:settings.reset-account-form />

        <livewire:settings.delete-user-form />
    </section>
</x-settings.layout>
