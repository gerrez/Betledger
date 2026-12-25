{{-- A LineChart (`chart`): its axis, line, marks and dates, a label at the point pointed at or tapped, and the table for screen readers, captioned with `title`. --}}
@props(['chart', 'title'])

<x-chart.picker {{ $attributes->class('flex gap-3') }}>
    <x-chart.axis :ticks="$chart->ticks" class="min-w-11" style="height: {{ $chart::HEIGHT }}px" />

    <div class="@container flex min-w-0 grow flex-col gap-2">
        <x-chart.plot :count="count($chart->points)" class="touch-pan-y" style="height: {{ $chart::HEIGHT }}px">
            <svg width="100%" height="{{ $chart::HEIGHT }}" viewBox="0 0 {{ $chart::WIDTH }} {{ $chart::HEIGHT }}" preserveAspectRatio="none" role="img" aria-label="{{ $chart->description }}" class="overflow-visible">
                <x-chart.gridlines :ticks="$chart->ticks" />
                @if ($chart->area !== null)
                    <path d="{{ $chart->area }}" class="fill-accent-soft" stroke="none" />
                @endif
                <path d="{{ $chart->line }}" fill="none" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" class="stroke-accent" />
            </svg>

            @foreach ($chart->points as $point)
                <div wire:key="point-{{ $loop->index }}" aria-hidden="true" style="left: {{ $point['left'] }}; top: {{ $point['top'] }}" class="pointer-events-none absolute">
                    {{-- Outside the line's bend: what raises it from below, what lowers it from above. --}}
                    @foreach ($point['marks'] as $mark)
                        <x-chart.mark :is-up="$mark['isUp']" @class(['absolute -translate-x-1/2', 'top-1.5' => $mark['isUp'], 'bottom-1.5' => ! $mark['isUp']]) />
                    @endforeach

                    <div x-show="active === {{ $loop->iteration }}" style="display: none" class="relative z-10">
                        <span class="absolute size-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-surface bg-accent"></span>
                        <span @class([
                            'absolute flex flex-col whitespace-nowrap rounded-lg border border-line bg-surface px-2.5 py-1.5 text-xs shadow-sm',
                            'right-2.5' => $point['isRightHalf'],
                            'left-2.5' => ! $point['isRightHalf'],
                            'top-2.5' => $point['isNearTop'],
                            'bottom-2.5' => ! $point['isNearTop'],
                        ])>
                            <span class="text-muted">{{ $point['label'] }}</span>
                            <span class="font-semibold">{{ $point['value'] }}</span>
                            @foreach ($point['notes'] as $note)
                                <span class="text-muted">{{ $note }}</span>
                            @endforeach
                            {{-- Only the amount: words would make the label too wide for a phone. --}}
                            @foreach ($point['marks'] as $mark)
                                <span class="flex items-center gap-1.5"><x-chart.mark :is-up="$mark['isUp']" />{{ $mark['amount'] }}</span>
                            @endforeach
                        </span>
                    </div>
                </div>
            @endforeach
        </x-chart.plot>

        <x-chart.table :caption="$title.': '.$chart->caption" :headings="$chart->headings" :rows="$chart->tableRows()" />

        <div aria-hidden="true" class="relative h-4 text-xs text-muted">
            @foreach ($chart->dates as $date)
                <span
                    wire:key="date-{{ $loop->index }}"
                    style="left: {{ $date['left'] }}"
                    @class([
                        'absolute top-0 whitespace-nowrap',
                        '-translate-x-full' => $date['isLast'],
                        '-translate-x-1/2' => ! $date['isLast'],
                        '@max-sm:hidden' => $date['isMinor'],
                    ])
                >{{ $date['label'] }}</span>
            @endforeach
        </div>
    </div>
</x-chart.picker>
