{{-- Drawdown over time (DrawdownChart, `$drawdown`). --}}
<x-chart.card title="Drawdown over time" :caption="$drawdown->line?->caption">
    @if ($drawdown->line === null)
        <p class="text-sm text-muted">Your profit has never been below its best so far.</p>
    @else
        <p class="flex flex-wrap gap-x-4 text-[13px]">
            <span><span class="text-muted">Deepest</span> <x-money :amount="$drawdown->deepest" class="font-semibold" /> <span class="text-muted">on {{ $drawdown->deepestOn }}</span></span>
            <span><span class="text-muted">After the last bet</span> <x-money :amount="$drawdown->last" class="font-semibold" /></span>
        </p>

        <x-chart.line :chart="$drawdown->line" title="Drawdown over time" />

        <p class="text-[13px] text-muted">How far your betting profit is below its best so far: 0 at a new high. Deposits and withdrawals don’t count.</p>
    @endif
</x-chart.card>
