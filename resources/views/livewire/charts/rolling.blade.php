{{-- Rolling ROI or strike rate (RollingChart, `$rolling`): a line with a point per settled bet. --}}
<x-chart.card title="Form over your last bets" :caption="$rolling->name.' of the last '.$rolling->window.' settled bets'">
    <div class="flex flex-wrap gap-2">
        <x-chart.switch label="Show as form" property="form" :options="['roi' => 'ROI', 'strike' => 'Strike']" :selected="$rolling->showsStrikeRate ? 'strike' : 'roi'" />
        <x-chart.switch label="Number of bets to look back" property="window" :options="array_combine($rolling::WINDOWS, $rolling::WINDOWS)" :selected="$rolling->window" />
    </div>

    @if ($rolling->line === null)
        <p class="text-sm text-muted">{{ $rolling->emptyText }}</p>
    @else
        <p class="text-[13px]">
            <span class="text-muted">After the last bet</span>
            <span @class(['font-semibold', 'text-profit' => $rolling->lastTone === 'profit', 'text-loss' => $rolling->lastTone === 'loss'])>{{ $rolling->last }}</span>
        </p>

        <x-chart.line :chart="$rolling->line" :title="$rolling->name" />

        <p class="text-[13px] text-muted">
            @if ($rolling->showsStrikeRate)
                This line is noisy: at odds around 2.00, the strike rate of 100 bets swings by roughly ±10 points from luck alone. Fewer bets swing more.
            @else
                This line is noisy: at odds around 2.00 and level stakes, the ROI of 100 bets swings by roughly ±20 points from luck alone. Longer odds and fewer bets swing more.
            @endif
        </p>
    @endif
</x-chart.card>
