@props([
    'heading',
    'subheading' => null,
])

{{--
    A settings page. Below 1024 px it stands on its own, with ‹ Settings back to the list;
    on desktop the grouped menu sits beside it.
--}}
<div class="lg:flex lg:items-start lg:gap-10">
    <x-settings.menu class="hidden w-[220px] shrink-0 lg:flex" />

    <div class="min-w-0 flex-1">
        <x-back-link :href="route('settings.index')" class="lg:hidden">Settings</x-back-link>

        <x-page-heading :title="$heading" :description="$subheading" />

        <div class="w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
