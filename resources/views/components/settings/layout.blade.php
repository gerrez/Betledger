@props([
    'heading',
    'subheading' => null,
])

{{--
    A settings page. Below 1024 px it stands on its own (the app layout adds "‹ Settings"
    back to the list); on desktop the grouped menu sits beside it.
--}}
<div class="lg:flex lg:items-start lg:gap-10">
    {{-- Rendered once per page: a Livewire update on the page (whose request URL isn't the page's) leaves it alone. --}}
    <x-settings.menu side wire:ignore class="hidden w-[220px] shrink-0 lg:flex" />

    <div class="min-w-0 flex-1">
        <x-page-heading :title="$heading" :description="$subheading" />

        <div class="w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
