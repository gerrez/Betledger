{{-- Losing-run lengths (LosingRunsChart, `$losingRuns`; null without losses): a column per length, scrolling sideways when there are many. --}}
<x-chart.card title="Losing-run lengths" caption="Losses in a row">
    @if ($losingRuns === null)
        <p class="text-sm text-muted">None of these bets lost.</p>
    @else
        <p class="text-[13px]"><span class="text-muted">Longest</span> <span class="font-semibold">{{ $losingRuns->longest }}</span></p>

        <x-chart.picker class="flex flex-col gap-2">
            <div aria-hidden="true" class="min-h-5 text-[13px]">
                <p x-show="active === null" class="text-muted">Point at or tap a column for its count.</p>

                @foreach ($losingRuns->runs as $run)
                    <p wire:key="figures-{{ $run['length'] }}" x-show="active === {{ $loop->iteration }}" style="display: none">
                        <span class="text-muted">{{ $run['name'] }}</span> <span class="font-semibold">{{ $run['times'] }}</span>
                    </p>
                @endforeach
            </div>

            <div class="flex gap-3">
                <x-chart.axis :ticks="$losingRuns->ticks" class="mt-2 min-w-6 shrink-0" style="height: {{ $losingRuns::HEIGHT }}px" />

                {{-- The padding holds the overhang of the last column's "Longest". --}}
                <div class="min-w-0 grow overflow-x-auto px-2">
                    <x-chart.plot :count="count($losingRuns->runs)" columns class="pt-2" style="min-width: {{ count($losingRuns->runs) * 2 }}rem">
                        <div aria-hidden="true" class="absolute inset-0 flex">
                            @foreach ($losingRuns->runs as $run)
                                <span wire:key="column-{{ $run['length'] }}" x-bind:class="active === {{ $loop->iteration }} && 'bg-ink/5'" class="flex-1 rounded-lg"></span>
                            @endforeach
                        </div>

                        <div style="height: {{ $losingRuns::HEIGHT }}px" class="relative">
                            <svg width="100%" height="{{ $losingRuns::HEIGHT }}" viewBox="0 0 1000 {{ $losingRuns::HEIGHT }}" preserveAspectRatio="none" role="img" aria-label="How often you lost 1 or more bets in a row; longest: {{ $losingRuns->longest }}" class="absolute inset-0 overflow-visible">
                                <x-chart.gridlines :ticks="$losingRuns->ticks" />
                            </svg>

                            <div aria-hidden="true" class="absolute inset-0 flex">
                                @foreach ($losingRuns->runs as $run)
                                    <span wire:key="bar-{{ $run['length'] }}" class="relative flex-1">
                                        @if ($run['bar'] !== null)
                                            <x-chart.bar :bar="$run['bar']" />
                                        @endif
                                    </span>
                                @endforeach
                            </div>
                        </div>

                        <ol aria-hidden="true" class="relative mt-2 flex h-9 text-xs leading-4">
                            @foreach ($losingRuns->runs as $run)
                                <li wire:key="length-{{ $run['length'] }}" class="flex min-w-0 flex-1 flex-col items-center">
                                    <span @class(['font-semibold' => $run['isLongest'], 'text-muted' => ! $run['isLongest']])>{{ $run['length'] }}</span>
                                    @if ($run['isLongest'])
                                        <span class="font-semibold whitespace-nowrap">Longest</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </x-chart.plot>
                </div>
            </div>
        </x-chart.picker>

        <x-chart.table caption="Losing-run lengths" :headings="['Losses in a row', 'How often']" :rows="$losingRuns->tableRows()" />

        <p class="text-[13px] text-muted">A push neither extends nor ends a run, and a lost free bet is a loss.</p>
    @endif
</x-chart.card>
