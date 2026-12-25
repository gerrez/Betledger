{{-- One cell of the month × sport heatmap: nothing without bets, else the figure on its shade, linked to the bets. --}}
@if ($cell !== null)
    @php
        $shade = [
            'profit' => ['', 'bg-profit-fill/15', 'bg-profit-fill/25', 'bg-profit-fill/35', 'bg-profit-fill/45', 'bg-profit-fill/60'],
            'loss' => ['', 'bg-loss-fill/15', 'bg-loss-fill/25', 'bg-loss-fill/35', 'bg-loss-fill/45', 'bg-loss-fill/60'],
        ][$cell['tone']][$cell['level']] ?? '';
        $classes = [
            'relative flex h-11 items-center justify-center rounded-md whitespace-nowrap',
            $shade,
            // Unshaded figures (all bets) say profit or loss in the text's colour too.
            'text-profit' => $cell['level'] === 0 && $cell['tone'] === 'profit',
            'text-loss' => $cell['level'] === 0 && $cell['tone'] === 'loss',
            'bg-ink/5' => $cell['level'] === 0 && $cell['tone'] === 'even',
        ];
        $betCount = \App\Livewire\Bets\Feedback::betCount($cell['bets']);
    @endphp

    @if ($cell['href'] === null)
        <span @class($classes)>{{ $cell['text'] }}<span class="sr-only">, {{ $betCount }}</span></span>
    @else
        <a href="{{ $cell['href'] }}" wire:navigate @class([...$classes, 'hover:ring-2 hover:ring-accent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent'])>{{ $cell['text'] }}<span class="sr-only">, view {{ $betCount }}</span></a>
    @endif
@endif
