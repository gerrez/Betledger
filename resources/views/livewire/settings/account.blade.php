<x-settings.layout heading="Account" subheading="Your name, email and password, and resetting or deleting your account.">
    <div class="space-y-10">
        <livewire:settings.profile />

        <livewire:settings.password />

        <x-settings.section heading="Danger zone" class="rounded-2xl border border-loss/40 p-5">
            <div class="space-y-8">
                <livewire:settings.reset-account-form />

                <livewire:settings.delete-user-form />
            </div>
        </x-settings.section>
    </div>
</x-settings.layout>
