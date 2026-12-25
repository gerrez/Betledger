{{-- Month × sport heatmap (SportHeatmap, `$heatmap`): a table that needs no JavaScript, the newest month in view. --}}
<x-chart.card title="Month × sport heatmap" :caption="($heatmap->showsRoi ? 'ROI' : 'Profit in '.$currency->value).', by month of the event'">
    <div role="group" aria-label="Show in the heatmap" class="flex gap-1 self-start rounded-full bg-line p-1">
        @foreach (['profit' => 'Profit', 'roi' => 'ROI'] as $value => $label)
            <button
                type="button"
                wire:key="measure-{{ $value }}"
                wire:click="$set('measure', '{{ $value }}')"
                aria-pressed="{{ ($value === 'roi') === $heatmap->showsRoi ? 'true' : 'false' }}"
                @class([
                    'h-11 min-w-16 rounded-full px-3 text-[13px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:h-9',
                    'bg-surface font-semibold text-ink shadow-sm' => ($value === 'roi') === $heatmap->showsRoi,
                    'font-medium text-muted hover:text-ink' => ($value === 'roi') !== $heatmap->showsRoi,
                ])
            >{{ $label }}</button>
        @endforeach
    </div>

    {{-- Twelve months fill the width; narrower ones than the figures need scroll sideways instead. A reversed row starts scrolled to its right end. --}}
    <div class="@container">
        <div class="relative flex flex-row-reverse overflow-x-auto pb-1">
            <table
                class="shrink-0 table-fixed border-collapse text-[13px] [--sport:6rem] sm:[--sport:8rem]"
                style="--column: max({{ $heatmap->longestText }}ch + 0.75rem, (100cqw - var(--sport)) / {{ min(count($heatmap->months), 12) }}); width: calc(var(--sport) + {{ count($heatmap->months) }} * var(--column))"
            >
                <caption class="sr-only">{{ $heatmap->showsRoi ? 'ROI' : 'Profit' }} by sport and month</caption>
                <colgroup>
                    <col style="width: var(--sport)">
                    <col span="{{ count($heatmap->months) }}" style="width: var(--column)">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="sticky left-0 z-10 bg-surface pr-2 pb-1 text-left align-bottom text-xs font-medium text-muted">Sport</th>
                        @foreach ($heatmap->months as $month)
                            <th scope="col" wire:key="heading-{{ $month['key'] }}" class="pb-1 text-center align-bottom text-xs leading-4 font-medium">
                                <span aria-hidden="true" class="block text-muted">{{ $month['year'] }}</span>
                                <span aria-hidden="true">{{ $month['label'] }}</span>
                                <span class="sr-only">{{ $month['name'] }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($heatmap->sports as $sport)
                        <tr wire:key="sport-{{ $sport['key'] }}">
                            <th scope="row" class="sticky left-0 z-10 bg-surface py-px pr-2 text-left font-medium break-words">{{ $sport['name'] }}</th>
                            @foreach ($sport['cells'] as $cell)
                                <td wire:key="cell-{{ $sport['key'] }}-{{ $heatmap->months[$loop->index]['key'] }}" class="p-px text-center">
                                    @include('livewire.charts.sports-cell')
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" class="sticky left-0 z-10 border-t border-line bg-surface pt-1 pr-2 text-left font-semibold">All bets</th>
                        @foreach ($heatmap->all as $cell)
                            <td wire:key="cell-all-{{ $heatmap->months[$loop->index]['key'] }}" class="border-t border-line px-px pt-1 text-center font-semibold">
                                @include('livewire.charts.sports-cell')
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <p class="text-[13px] text-muted">
        Accumulators count under every sport they include, so the sports can add up to more than “All bets”.
        @if ($heatmap->showsRoi)
            The colour is as deep as it gets from ±{{ intdiv(\App\Livewire\Charts\MonthlyChart::ROI_LIMIT, 100) }}%.
        @else
            The deeper the colour, the bigger the amount.
        @endif
    </p>
</x-chart.card>
