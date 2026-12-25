{{-- The KPI tiles of one bankroll row or the total: expects $figures (FiguresDisplay) and $showsProfit (an account's row has its profit in its heading). --}}
<dl @class(['grid grid-cols-2 gap-3', 'sm:grid-cols-3' => $showsProfit, 'sm:grid-cols-4' => ! $showsProfit])>
    <div class="flex flex-col gap-1 rounded-2xl border border-line px-4 py-3">
        <dt class="text-[13px] text-muted">Bets</dt>
        <dd class="text-[17px] font-semibold tabular-nums">{{ $figures->bets }}</dd>
    </div>

    <div class="flex flex-col gap-1 rounded-2xl border border-line px-4 py-3">
        <dt class="text-[13px] text-muted">In open bets</dt>
        <dd class="text-[17px] font-semibold tabular-nums"><x-money :amount="$figures->openStake" /></dd>
    </div>

    <div class="flex flex-col gap-1 rounded-2xl border border-line px-4 py-3">
        <dt class="text-[13px] text-muted">Turnover</dt>
        <dd class="text-[17px] font-semibold tabular-nums"><x-money :amount="$figures->turnover" /></dd>
    </div>

    <div class="flex flex-col gap-1 rounded-2xl border border-line px-4 py-3">
        <dt class="text-[13px] text-muted">ROI</dt>
        <dd @class([
            'text-[17px] font-semibold tabular-nums',
            'text-profit' => $figures->roiTone === 'profit',
            'text-loss' => $figures->roiTone === 'loss',
        ])>{{ $figures->roi }}</dd>
    </div>

    @if ($showsProfit)
        {{-- The fifth tile fills its row, so none is left alone. --}}
        <div class="col-span-2 flex flex-col gap-1 rounded-2xl border border-line px-4 py-3 sm:col-span-2">
            <dt class="text-[13px] text-muted">Profit</dt>
            <dd class="text-[17px] font-semibold"><x-money :amount="$figures->profit" /></dd>
        </div>
    @endif
</dl>
