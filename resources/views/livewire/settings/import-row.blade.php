<div class="flex items-start justify-between gap-4">
    <div class="min-w-0">
        <p class="text-sm font-medium">{{ $bet['event'] }}</p>
        <p class="mt-0.5 text-sm text-muted tabular-nums">{{ $bet['pick'] }}</p>
        <p class="mt-0.5 text-xs text-muted tabular-nums">{{ $bet['placed'] }} · stake {{ $bet['stake']->text }}@if ($bet['isFreeBet']) (free bet)@endif</p>

        @if ($bet['warning'] !== null)
            <p class="mt-1 text-xs text-loss tabular-nums">{{ $bet['warning'] }}</p>
        @endif
    </div>

    <div class="shrink-0 text-end tabular-nums">
        <p class="text-sm font-medium">{{ $bet['result'] }}</p>

        @if ($bet['profit'] !== null)
            <p class="text-sm"><x-money :amount="$bet['profit']" /></p>
        @endif

        @if ($bet['payoutNote'] !== null)
            <p class="text-xs text-muted">{{ $bet['payoutNote'] }}</p>
        @endif
    </div>
</div>
