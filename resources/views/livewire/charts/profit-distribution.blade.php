{{-- Profit per bet (ProfitDistributionChart, `$distribution`): a column per band of profit. --}}
<x-chart.card title="Profit per bet" caption="Bets by what they made">
    <x-chart.picker class="flex flex-col gap-2">
        <div aria-hidden="true" class="min-h-10 text-[13px]">
            <p x-show="active === null" class="text-muted">Is your profit spread out, or carried by a few big wins? Point at or tap a column for its bets.</p>

            @foreach ($distribution->bins as $bin)
                <p wire:key="figures-{{ $loop->index }}" x-show="active === {{ $loop->iteration }}" style="display: none" class="flex flex-wrap gap-x-3">
                    <span class="font-semibold">{{ $bin['name'] }}</span>
                    <span class="text-muted">{{ $bin['betCount'] }}</span>
                    @if ($bin['bets'] > 0)
                        <span><span class="text-muted">Together</span> <x-money :amount="$bin['profit']" class="font-semibold" /></span>
                    @endif
                </p>
            @endforeach
        </div>

        <div class="mt-1 flex gap-3">
            <x-chart.axis :ticks="$distribution->ticks" class="min-w-6 shrink-0" style="height: {{ $distribution::HEIGHT }}px" />

            <div class="flex min-w-0 grow flex-col gap-2">
                <x-chart.plot :count="count($distribution->bins)" columns class="touch-pan-y">
                    <x-chart.bars :ticks="$distribution->ticks" :height="$distribution::HEIGHT" label="Number of settled bets by profit per bet, from the biggest losses to the biggest wins">
                        @foreach ($distribution->bins as $bin)
                            <span wire:key="bar-{{ $loop->index }}" class="relative flex-1">
                                @if ($bin['bar'] !== null)
                                    <x-chart.bar :bar="$bin['bar']" />
                                @endif
                            </span>
                        @endforeach
                    </x-chart.bars>
                </x-chart.plot>

                <div aria-hidden="true" class="relative h-4 text-xs text-muted">
                    @foreach ($distribution->edges as $edge)
                        <span wire:key="edge-{{ $loop->index }}" style="left: {{ $edge['left'] }}" class="absolute top-0 -translate-x-1/2 whitespace-nowrap">{{ $edge['label'] }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </x-chart.picker>

    <x-chart.table caption="Profit per bet" :headings="['Profit', 'Settled bets', 'Together']" :rows="$distribution->tableRows()" />

    <p class="text-[13px] text-muted">The grey column is bets that made exactly 0: void, break-even and lost free bets. The order of the bets doesn’t count, so this says nothing about losing runs.</p>
</x-chart.card>
