<div class="flex flex-col gap-5">
    <div class="flex flex-col gap-1">
        <h1 class="text-[26px] font-semibold tracking-tight lg:text-[30px]">Charts</h1>
        <p class="text-sm text-muted">All amounts in your base currency, {{ $currency->value }}</p>
    </div>

    @if (! $hasBets)
        <section class="rounded-[20px] border border-line bg-surface p-5">
            <p class="text-[15px] font-medium">No charts yet</p>
            <p class="mt-1 text-sm text-muted">Record your bets and settle them, and your results month by month show up here.</p>

            <x-setup-step-button :step="$setupStep" class="mt-4" />
        </section>
    @else
        @include('livewire.statistics.filter-bar')

        {{-- Only for the cards drawn from the bets that pass the filters. --}}
        @if (! $hasMatchingBets)
            <section class="rounded-[20px] border border-line bg-surface p-5">
                <p class="text-[15px] font-medium">{{ $chips !== [] ? 'No settled bets match these filters' : 'No settled bets in this date range' }}</p>
                <p class="mt-1 text-sm text-muted">The charts count settled bets by the date of their event, or the day you cashed out if that was earlier.</p>

                @if ($chips !== [])
                    <flux:button size="sm" wire:click="clearFilters" class="mt-3">Clear filters</flux:button>
                @endif
            </section>
        @else
            <x-chart.section title="Am I improving?">
                @include('livewire.charts.monthly')
                @include('livewire.charts.rolling')
            </x-chart.section>

            <x-chart.section title="Where do I win or lose?">
                @include('livewire.charts.sports')
            </x-chart.section>

            <x-chart.section title="How bad do losing runs get?">
                @include('livewire.charts.drawdown')
                @include('livewire.charts.losing-runs')
                @include('livewire.charts.profit-distribution')
            </x-chart.section>
        @endif

        <x-chart.section title="Money">
            @include('livewire.charts.bankroll')
        </x-chart.section>

        @include('livewire.statistics.filter-sheet')
    @endif
</div>
