{{-- A chart's values for screen readers. sr-only goes on a wrapper: a table ignores its 1 px width and widens the page. --}}
@props(['caption', 'headings', 'rows'])

<div class="sr-only">
    <table>
        <caption>{{ $caption }}</caption>
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th scope="col">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr wire:key="chart-row-{{ $loop->index }}">
                    @foreach ($row as $cell)
                        @if ($loop->first)
                            <th scope="row">{{ $cell }}</th>
                        @else
                            <td>{{ $cell }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
