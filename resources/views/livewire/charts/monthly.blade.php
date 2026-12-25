{{-- Profit and ROI per month (MonthlyChart, `$monthly`): two plots that share their columns and scroll together, the newest month in view. --}}
<x-chart.card title="Profit and ROI per month" caption="By month of the event">
    <x-chart.picker class="flex flex-col gap-2">
        <div aria-hidden="true" class="min-h-10 text-[13px] sm:min-h-5">
            <p x-show="active === null" class="text-muted">Point at or tap a column for its figures. Tap a month’s name to see its bets.</p>

            @foreach ($monthly->months as $month)
                <p wire:key="figures-{{ $month['key'] }}" x-show="active === {{ $loop->iteration }}" style="display: none" class="flex flex-wrap gap-x-3">
                    <span class="font-semibold">{{ $month['name'] }}</span>
                    @if ($month['bets'] === 0)
                        <span class="text-muted">No settled bets</span>
                    @else
                        <span><span class="text-muted">Profit</span> <x-money :amount="$month['profit']" class="font-semibold" /></span>
                        <span>
                            <span class="text-muted">ROI</span>
                            <span @class(['font-semibold', 'text-profit' => $month['roiTone'] === 'profit', 'text-loss' => $month['roiTone'] === 'loss'])>{{ $month['roi'] }}</span>
                        </span>
                        <span class="text-muted">{{ $month['betCount'] }}</span>
                    @endif
                </p>
            @endforeach
        </div>

        <div class="flex gap-3">
            {{-- The rows here are as high as the ones beside them: a heading, the profit plot, a heading, the ROI plot, room for the label of a clipped loss, and the months. --}}
            <div aria-hidden="true" class="flex min-w-11 shrink-0 flex-col text-right text-xs">
                <span class="h-7 font-semibold">Profit</span>
                <x-chart.axis :ticks="$monthly->profitTicks" style="height: {{ $monthly::PROFIT_HEIGHT }}px" />
                <span class="h-12 pt-4 font-semibold">ROI</span>
                <x-chart.axis :ticks="$monthly->roiTicks" style="height: {{ $monthly::ROI_HEIGHT }}px" />
                <span class="mt-10 leading-4 text-muted">Bets</span>
            </div>

            {{-- A reversed row starts scrolled to its right end. --}}
            <div class="flex min-w-0 grow flex-row-reverse overflow-x-auto">
                <x-chart.plot :count="count($monthly->months)" columns class="w-full shrink-0" style="min-width: {{ count($monthly->months) * 2.75 }}rem">
                    <div aria-hidden="true" class="absolute inset-0 flex">
                        @foreach ($monthly->months as $month)
                            <span wire:key="column-{{ $month['key'] }}" x-bind:class="active === {{ $loop->iteration }} && 'bg-ink/5'" class="flex-1 rounded-lg"></span>
                        @endforeach
                    </div>

                    @foreach ([
                        ['name' => 'Profit', 'bar' => 'profitBar', 'ticks' => $monthly->profitTicks, 'height' => $monthly::PROFIT_HEIGHT, 'class' => 'mt-7'],
                        ['name' => 'ROI', 'bar' => 'roiBar', 'ticks' => $monthly->roiTicks, 'height' => $monthly::ROI_HEIGHT, 'class' => 'mt-12'],
                    ] as $plot)
                        <div wire:key="plot-{{ $plot['bar'] }}" style="height: {{ $plot['height'] }}px" class="relative {{ $plot['class'] }}">
                            <svg width="100%" height="{{ $plot['height'] }}" viewBox="0 0 1000 {{ $plot['height'] }}" preserveAspectRatio="none" role="img" aria-label="{{ $plot['name'] }} {{ $monthly->description }}" class="absolute inset-0 overflow-visible">
                                <x-chart.gridlines :ticks="$plot['ticks']" />
                            </svg>

                            <div aria-hidden="true" class="absolute inset-0 flex">
                                @foreach ($monthly->months as $month)
                                    <span wire:key="bar-{{ $month['key'] }}" class="relative flex-1">
                                        @if ($month[$plot['bar']] !== null)
                                            <x-chart.bar :bar="$month[$plot['bar']]" :label="$month[$plot['bar']]['isClipped'] ? $month['clippedRoi'] : null" :faded="$month['isFaded']" />
                                        @endif
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <ol class="relative mt-6 flex">
                        @foreach ($monthly->months as $month)
                            <li wire:key="month-{{ $month['key'] }}" class="min-w-0 flex-1 text-center text-xs leading-4">
                                @if ($month['href'] === null)
                                    <span class="flex min-h-13 flex-col text-muted">
                                        <span>{{ $month['label'] }}</span>
                                        <span>0</span>
                                        <span>{{ $month['year'] }}</span>
                                    </span>
                                @else
                                    <a
                                        href="{{ $month['href'] }}"
                                        wire:navigate
                                        x-on:focus="active = {{ $loop->iteration }}"
                                        aria-label="{{ $month['name'] }}: view its {{ $month['bets'] }} settled {{ Str::plural('bet', $month['bets']) }}"
                                        class="group flex min-h-13 flex-col rounded-lg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent"
                                    >
                                        <span class="font-medium text-accent-content group-hover:underline">{{ $month['label'] }}</span>
                                        <span>{{ $month['bets'] }}</span>
                                        <span class="text-muted">{{ $month['year'] }}</span>
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-chart.plot>
            </div>
        </div>
    </x-chart.picker>

    <x-chart.table
        caption="Profit and ROI per month"
        :headings="['Month', 'Profit', 'ROI', 'Settled bets']"
        :rows="$monthly->tableRows()"
    />

    @if ($monthly->hasFadedMonths || $monthly->hasClippedRoi)
        <p class="text-[13px] text-muted">
            @if ($monthly->hasFadedMonths)
                Faded months have fewer than {{ $monthly::FEW_BETS }} bets, so one result can decide them.
            @endif
            @if ($monthly->hasClippedRoi)
                ROI bars stop at ±{{ intdiv($monthly::ROI_LIMIT, 100) }}%; one that goes further shows its value.
            @endif
        </p>
    @endif
</x-chart.card>
