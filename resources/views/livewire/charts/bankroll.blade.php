{{-- Bankroll balance over time (BankrollChart, `$bankroll`). It has every bet, so it shows whatever the filters leave. --}}
<x-chart.card title="Bankroll balance over time" :caption="$bankroll?->line->caption">
    @if ($bankroll === null)
        <p class="text-sm text-muted">
            No balance to show for this date range: the line starts on the day of your first deposit or bet.
            Add your deposits and withdrawals on the <flux:link :href="route('bankroll.index')" wire:navigate>Bankroll</flux:link> page.
        </p>
    @else
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 text-[13px]">
            <p class="flex flex-wrap gap-x-4">
                @if ($bankroll->opening !== null)
                    <span><span class="text-muted">Before {{ $bankroll->from }}</span> <x-money :amount="$bankroll->opening" class="font-semibold" /></span>
                @endif
                <span><span class="text-muted">On {{ $bankroll->to }}</span> <x-money :amount="$bankroll->last" class="font-semibold" /></span>
            </p>
            <p aria-hidden="true" class="flex gap-x-4 text-muted">
                <span class="flex items-center gap-1.5"><x-chart.mark is-up />Deposits</span>
                <span class="flex items-center gap-1.5"><x-chart.mark :is-up="false" />Withdrawals</span>
            </p>
        </div>

        <x-chart.line :chart="$bankroll->line" title="Bankroll balance over time" />

        <p class="text-[13px] text-muted">
            The past is valued at today’s exchange rates, so it can change when a rate does. Only the date range applies here, not the other filters.
            @if ($bankroll->line->area === null)
                The scale doesn’t start at 0.
            @endif
            @if ($bankroll->leavesAccountsOut)
                Accounts left out of your total balance are left out here too, so a transfer to or from one moves the line.
            @endif
        </p>
    @endif
</x-chart.card>
