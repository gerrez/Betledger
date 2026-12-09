<x-settings.layout heading="Import" subheading="Add bets from a Sportmarket orders export or from a BetLedger export. You see every bet before anything is saved.">
    @if ($preview === null)
        <form wire:submit="preview" class="my-6 w-full space-y-6">
            <flux:radio.group wire:model.live="format" label="File">
                <flux:radio :value="\App\Livewire\Settings\Import::SPORTMARKET" label="Sportmarket orders export" description="Your settled orders (Orders → CSV), at the bookmaker you choose." />
                <flux:radio :value="\App\Livewire\Settings\Import::BETLEDGER" label="BetLedger export" description="The file from Settings → Export, e.g. from another account or a backup." />
            </flux:radio.group>

            @if ($isBetLedger)
                <flux:input type="file" wire:model="file" label="BetLedger export" accept=".csv" description:trailing="Each bet goes to your bookmaker of the same name and currency; add any that are missing first. Bets imported from Sportmarket before are skipped; other bets are added every time you import the file." />

                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="file">Preview</flux:button>
            @elseif ($bookmakers->isEmpty())
                <flux:text>
                    Add the bookmaker to import the bets to on the
                    <flux:link :href="route('bookmakers.index')" wire:navigate>Bookmakers</flux:link> page first.
                </flux:text>
            @else
                <x-select wire:model.live="bookmaker" label="Bookmaker">
                    @foreach ($bookmakers as $option)
                        <x-select.option :value="(string) $option->id">{{ $option->name }} ({{ $option->currency->value }})</x-select.option>
                    @endforeach
                </x-select>

                <flux:input type="file" wire:model="file" label="Sportmarket orders export" accept=".csv" description:trailing="The bookmaker must be in the file’s currency. Orders imported before are skipped, also ones whose bet is in Settings → Deleted bets, so you can import a newer export of the same orders." />

                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="file">Preview</flux:button>
            @endif
        </form>
    @else
        <div class="my-6 w-full space-y-6">
            <flux:text>{{ $preview['summary'] }} Nothing is saved until you import.</flux:text>

            @if ($preview['errors'] !== [])
                <section>
                    <flux:heading>Errors · {{ count($preview['errors']) }}</flux:heading>
                    <flux:text class="mt-1">These can’t be imported as they are. The rest is imported without them.</flux:text>

                    <ul class="mt-3 divide-y divide-line overflow-hidden rounded-[20px] border border-line bg-surface">
                        @foreach ($preview['errors'] as $item)
                            <li wire:key="error-{{ $item['key'] }}" class="px-5 py-3">
                                <p class="text-sm font-medium tabular-nums">{{ $item['title'] }}</p>
                                <p class="mt-0.5 text-sm text-loss">{{ $item['reason'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($preview['bets'] !== [])
                <section>
                    <flux:heading>To import · {{ count($preview['bets']) }}</flux:heading>

                    <ul class="mt-3 divide-y divide-line overflow-hidden rounded-[20px] border border-line bg-surface">
                        @foreach ($preview['bets'] as $index => $bet)
                            <li wire:key="bet-{{ $index }}" class="flex items-start justify-between gap-4 px-5 py-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium">{{ $bet['event'] }}</p>
                                    <p class="mt-0.5 text-sm text-muted tabular-nums">{{ $bet['pick'] }}</p>
                                    <p class="mt-0.5 text-xs text-muted tabular-nums">{{ $bet['placed'] }} · stake {{ $bet['stake'] }}</p>

                                    @if ($bet['warning'] !== null)
                                        <p class="mt-1 text-xs text-loss tabular-nums">{{ $bet['warning'] }}</p>
                                    @endif
                                </div>

                                <div class="shrink-0 text-end tabular-nums">
                                    <p class="text-sm font-medium">{{ $bet['result'] }}</p>

                                    @if ($bet['profit'] !== null)
                                        <p @class(['text-sm', 'text-profit' => $bet['tone'] === 'profit', 'text-loss' => $bet['tone'] === 'loss', 'text-muted' => $bet['tone'] === 'none'])>{{ $bet['profit'] }}</p>
                                    @endif

                                    @if ($bet['payoutNote'] !== null)
                                        <p class="text-xs text-muted">{{ $bet['payoutNote'] }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($preview['skipped'] !== [])
                <section>
                    <flux:heading>Skipped · {{ count($preview['skipped']) }}</flux:heading>

                    <ul class="mt-3 divide-y divide-line overflow-hidden rounded-[20px] border border-line bg-surface">
                        @foreach ($preview['skipped'] as $item)
                            <li wire:key="skipped-{{ $item['key'] }}" class="px-5 py-3">
                                <p class="text-sm font-medium tabular-nums">{{ $item['title'] }}</p>
                                <p class="mt-0.5 text-sm text-muted">{{ $item['reason'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <flux:error name="file" />

            <div class="flex flex-wrap items-center gap-2">
                @if ($preview['bets'] !== [])
                    <flux:button variant="primary" wire:click="import">
                        Import {{ count($preview['bets']) }} {{ count($preview['bets']) === 1 ? 'bet' : 'bets' }}
                    </flux:button>
                @else
                    <flux:text>There is nothing to import in this file.</flux:text>
                @endif

                <flux:button variant="ghost" wire:click="cancel">{{ $preview['bets'] === [] ? 'Choose another file' : 'Cancel' }}</flux:button>
            </div>
        </div>
    @endif
</x-settings.layout>
