{{-- The date range picker, Filters button and chips of a page that uses FiltersStatistics; its sheet is filter-sheet. --}}
<div class="flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        <flux:dropdown>
            <button
                type="button"
                aria-label="Date range: {{ $rangeLabel }}"
                class="flex h-11 shrink-0 cursor-pointer items-center gap-1.5 rounded-full border border-line bg-surface px-4 text-sm font-semibold text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:h-10"
            >
                <flux:icon.calendar variant="mini" class="text-muted" />
                {{ $rangeLabel }}
                <flux:icon.chevron-down variant="micro" class="text-muted" />
            </button>

            <flux:menu>
                <flux:menu.radio.group>
                    @foreach ($ranges as $option)
                        <flux:menu.radio
                            wire:key="range-{{ $option->value }}"
                            wire:click="useRange('{{ $option->value }}')"
                            :checked="$option === $selectedRange"
                        >{{ $option->label() }}</flux:menu.radio>
                    @endforeach
                </flux:menu.radio.group>
            </flux:menu>
        </flux:dropdown>

        <x-filters-button sheet="statistics-filters" :count="count($chips)" />
    </div>

    <p class="text-xs text-muted"><span class="font-medium text-ink">{{ $rangeDates }}</span> · settled bets count on the date of their event</p>

    @if ($isCustomRange)
        <div class="flex flex-wrap gap-3">
            <x-date-input wire:model.change.live="fromTyped" label="From" :format="$dateFormat" :max="$to !== '' ? $to : null" class="w-44" />
            <x-date-input wire:model.change.live="toTyped" label="To" :format="$dateFormat" :min="$from !== '' ? $from : null" class="w-44" />
        </div>
    @endif

    @if ($chips !== [])
        <div class="-mx-5 flex items-center gap-2 overflow-x-auto px-5 pb-0.5 lg:mx-0 lg:flex-wrap lg:px-0">
            <x-filter-chips :chips="$chips" />

            <button
                type="button"
                wire:click="clearFilters"
                class="h-11 shrink-0 rounded-full px-3 text-sm font-medium whitespace-nowrap text-accent-content hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:h-10"
            >Clear filters</button>
        </div>
    @endif
</div>
