{{-- The filters sheet that filter-bar's button opens, on a page that uses FiltersStatistics. --}}
<flux:modal name="statistics-filters" flyout class="w-full max-w-none md:w-[26rem]">
    <div class="flex flex-col gap-5">
        <flux:heading size="lg">Filters</flux:heading>

        <x-select wire:model.live="bookmaker" label="Bookmaker">
            <x-select.option value="">All bookmakers</x-select.option>
            @foreach ($bookmakers as $option)
                <x-select.option value="{{ $option->id }}" wire:key="bookmaker-{{ $option->id }}">{{ $option->name }}</x-select.option>
            @endforeach
        </x-select>

        <x-select wire:model.live="sport" label="Sport">
            <x-select.option value="">All sports</x-select.option>
            @foreach ($sports as $option)
                <x-select.option value="{{ $option->id }}" wire:key="sport-{{ $option->id }}">{{ $option->name }}</x-select.option>
            @endforeach
        </x-select>

        <x-select wire:model.live="competition" label="Competition">
            <x-select.option value="">All competitions</x-select.option>
            @foreach ($competitions as $sportName => $options)
                <x-select.group heading="{{ $sportName }}" wire:key="competition-group-{{ $loop->index }}">
                    @foreach ($options as $option)
                        <x-select.option value="{{ $option->id }}" wire:key="competition-{{ $option->id }}">{{ $option->name }}</x-select.option>
                    @endforeach
                </x-select.group>
            @endforeach
        </x-select>

        <x-select wire:model.live="team" label="Team">
            <x-select.option value="">All teams</x-select.option>
            @foreach ($teams as $sportName => $options)
                <x-select.group heading="{{ $sportName }}" wire:key="team-group-{{ $loop->index }}">
                    @foreach ($options as $option)
                        <x-select.option value="{{ $option->id }}" wire:key="team-{{ $option->id }}">{{ $option->name }}</x-select.option>
                    @endforeach
                </x-select.group>
            @endforeach
        </x-select>

        <x-select wire:model.live="market" label="Market">
            <x-select.option value="">All markets</x-select.option>
            @foreach ($markets as $option)
                <x-select.option value="{{ $option->id }}" wire:key="market-{{ $option->id }}">{{ $option->name }}</x-select.option>
            @endforeach
        </x-select>

        <x-select wire:model.live="tipster" label="Tipster">
            <x-select.option value="">All tipsters</x-select.option>
            @foreach ($tipsters as $option)
                <x-select.option value="{{ $option->id }}" wire:key="tipster-{{ $option->id }}">{{ $option->name }}</x-select.option>
            @endforeach
        </x-select>

        <x-select wire:model.live="tag" label="Tag">
            <x-select.option value="">All tags</x-select.option>
            @foreach ($tags as $option)
                <x-select.option value="{{ $option->id }}" wire:key="tag-{{ $option->id }}">{{ $option->name }}</x-select.option>
            @endforeach
        </x-select>

        <x-select wire:model.live="type" label="Bet type">
            <x-select.option value="">All bet types</x-select.option>
            @foreach ($types as $value => $label)
                <x-select.option value="{{ $value }}" wire:key="type-{{ $value }}">{{ $label }}</x-select.option>
            @endforeach
        </x-select>

        <button
            type="button"
            wire:click="toggleFreeBets"
            aria-pressed="{{ $includesFreeBets ? 'true' : 'false' }}"
            class="flex min-h-11 items-center gap-3 text-left text-sm font-medium text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
        >
            <span
                aria-hidden="true"
                @class([
                    'flex size-[18px] shrink-0 items-center justify-center rounded-[5px]',
                    'bg-accent text-accent-foreground' => $includesFreeBets,
                    'border-2 border-zinc-400' => ! $includesFreeBets,
                ])
            >
                @if ($includesFreeBets)
                    <flux:icon.check variant="micro" />
                @endif
            </span>
            Include free bets
        </button>

        <div class="flex gap-2">
            @if ($chips !== [])
                <flux:button wire:click="clearFilters">Clear filters</flux:button>
            @endif

            <flux:spacer />

            <flux:modal.close>
                <flux:button variant="primary">Show {{ $matchCount }}</flux:button>
            </flux:modal.close>
        </div>
    </div>
</flux:modal>
