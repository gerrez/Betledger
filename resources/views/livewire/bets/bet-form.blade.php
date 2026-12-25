<div class="mx-auto max-w-xl">
    <header class="mb-4 flex items-center gap-2">
        <a
            href="{{ $closeUrl }}"
            wire:navigate
            aria-label="Close"
            class="flex size-11 shrink-0 items-center justify-center rounded-[14px] border border-line bg-surface text-ink hover:bg-canvas"
        >
            <flux:icon.x-mark variant="mini" />
        </a>

        <h1 class="flex-1 pr-[52px] text-center text-xl font-semibold">{{ $bet === null ? 'New bet' : 'Edit bet' }}</h1>
    </header>

    @if ($bookmakers->isEmpty())
        <section class="rounded-[20px] border border-line bg-surface p-5">
            <p class="text-[15px] font-medium">Add a bookmaker first</p>
            <p class="mt-1 text-sm text-muted">Every bet is placed at one of your bookmakers, in its currency.</p>

            <x-setup-step-button :step="$setupStep" class="mt-4" />
        </section>
    @else
        <form wire:submit="save" class="flex flex-col gap-3" novalidate>
            <x-feedback-banner :feedback="$feedback" />

            @if ($settlement !== null)
                <section class="flex flex-col gap-1 rounded-[18px] border border-line bg-surface p-4 text-sm">
                    @if ($settlement['isCashedOut'])
                        <p class="text-[15px] font-medium">Cashed out · payout {{ $settlement['payout']->text }} · profit {{ $settlement['profit']->text }}</p>
                        <p class="text-muted">Results don't change the payout of a cashed-out bet. Changing the stake or free bet changes its profit.</p>
                    @else
                        <p class="text-[15px] font-medium">Settled · payout {{ $settlement['payout']->text }} · profit {{ $settlement['profit']->text }}</p>
                        <p class="text-muted">Changing the stake, odds, results or selections settles the bet again when you save.</p>
                    @endif
                    @if ($settlement['isManual'])
                        <p class="mt-1 font-medium text-loss">You entered this payout yourself. Changing the stake, free bet, odds, results or selections replaces it with the calculated payout.</p>
                    @endif
                </section>
            @endif

            <div role="group" aria-label="Bet type" class="grid grid-cols-2 gap-1 rounded-[14px] bg-line p-1">
                <button
                    type="button"
                    wire:click="useSingle"
                    @if ($isAccumulator) data-confirm="Only the first selection is kept; the others are removed." data-confirm-title="Switch to a single?" data-confirm-button="Keep first selection" @endif
                    aria-pressed="{{ $isAccumulator ? 'false' : 'true' }}"
                    @class([
                        'h-11 rounded-[11px] text-[15px]',
                        'bg-surface font-semibold text-ink shadow-sm' => ! $isAccumulator,
                        'font-medium text-muted' => $isAccumulator,
                    ])
                >Single</button>
                <button
                    type="button"
                    wire:click="useAccumulator"
                    aria-pressed="{{ $isAccumulator ? 'true' : 'false' }}"
                    @class([
                        'h-11 rounded-[11px] text-[15px]',
                        'bg-surface font-semibold text-ink shadow-sm' => $isAccumulator,
                        'font-medium text-muted' => ! $isAccumulator,
                    ])
                >Accumulator</button>
            </div>

            <section class="grid grid-cols-[minmax(0,1fr)_7rem] items-start gap-3 rounded-[18px] border border-line bg-surface p-4">
                <div class="col-span-2">
                    <x-select wire:model.live="bookmaker_id" label="Bookmaker">
                        @foreach ($bookmakers as $option)
                            <x-select.option :value="$option->id" wire:key="bookmaker-{{ $option->id }}">{{ $option->name }} · {{ $option->currency->value }}{{ $option->is_active ? '' : ' (inactive)' }}</x-select.option>
                        @endforeach
                    </x-select>
                </div>

                @if ($bet !== null)
                    <x-date-input wire:model.blur="placed_date" label="Placed" :format="$dateFormat" required />

                    <flux:input
                        wire:model.blur="placed_time"
                        label="Time"
                        aria-label="Time placed (24-hour)"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="5"
                        placeholder="HH:MM"
                        data-time-input
                        required
                    />

                    @if ($bet->isSettled())
                        <x-date-input wire:model.blur="settled_date" label="Settled" :format="$dateFormat" required />

                        <flux:input
                            wire:model.blur="settled_time"
                            label="Time"
                            aria-label="Time settled (24-hour)"
                            inputmode="numeric"
                            autocomplete="off"
                            maxlength="5"
                            placeholder="HH:MM"
                            data-time-input
                            required
                        />
                    @endif
                @endif
            </section>

            @foreach ($selections as $index => $selection)
                <section wire:key="selection-{{ $index }}-of-{{ count($selections) }}" class="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-4">
                    <div class="flex min-h-11 items-start gap-2">
                        <h2 class="flex min-h-11 shrink-0 items-center text-base font-semibold whitespace-nowrap">{{ $isAccumulator ? 'Selection '.($index + 1) : 'Selection' }}</h2>

                        <div class="min-w-0 flex-1">
                            <flux:input
                                wire:model.blur="selections.{{ $index }}.sport"
                                aria-label="Sport"
                                list="sports-list"
                                autocomplete="off"
                                placeholder="Sport, e.g. Football"
                                required
                            />
                            <flux:error name="selections.{{ $index }}.sport" />
                        </div>

                        @if (count($selections) > 2)
                            <button
                                type="button"
                                wire:click="removeSelection({{ $index }})"
                                aria-label="Remove selection {{ $index + 1 }}"
                                class="flex size-11 items-center justify-center rounded-xl text-muted hover:bg-canvas hover:text-ink"
                            >
                                <flux:icon.trash variant="mini" />
                            </button>
                        @endif
                    </div>

                    <div class="flex flex-col gap-2">
                        <span class="sr-only" id="teams-label-{{ $index }}">Teams / participants</span>

                        @if ($selection['teams'] !== [])
                            <ul class="flex flex-wrap gap-2" aria-labelledby="teams-label-{{ $index }}">
                                @foreach ($selection['teams'] as $teamIndex => $team)
                                    <li wire:key="team-{{ $index }}-{{ $teamIndex }}" class="flex h-9 items-center gap-1 rounded-full bg-accent-soft pr-1 pl-3 text-sm font-medium text-accent-soft-content">
                                        {{ $team }}
                                        <button
                                            type="button"
                                            wire:click="removeTeam({{ $index }}, {{ $teamIndex }})"
                                            aria-label="Remove {{ $team }}"
                                            class="relative flex size-7 items-center justify-center rounded-full after:absolute after:-inset-2 hover:bg-accent/15"
                                        >
                                            <flux:icon.x-mark variant="micro" />
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <div class="flex gap-2">
                            <x-combobox
                                id="team-name-{{ $index }}"
                                wire:model="selections.{{ $index }}.team_name"
                                aria-labelledby="teams-label-{{ $index }}"
                                list-label="Teams"
                                search="$wire.suggest('teams', $wire.selections[{{ $index }}].sport, query)"
                                on-pick="$wire.addTeam({{ $index }})"
                                :adds-on-enter="true"
                                placeholder="Teams / participants"
                                class="flex-1"
                            />
                            <flux:button wire:click="addTeam({{ $index }})" icon="plus">Add</flux:button>
                        </div>

                        <flux:error name="selections.{{ $index }}.teams" class="mt-0" />
                    </div>

                    <div class="grid grid-cols-[minmax(0,1fr)_7rem] items-start gap-3">
                        <flux:input wire:model.blur="selections.{{ $index }}.pick" label="Pick" autocomplete="off" placeholder="e.g. Arsenal −0.25" required />

                        <flux:input
                            wire:model.live.debounce.400ms="selections.{{ $index }}.odds"
                            :loading="false"
                            label="Odds"
                            inputmode="decimal"
                            autocomplete="off"
                            placeholder="1.95"
                            required
                        />
                    </div>

                    @if ($derivedEventNames[$index] === null)
                        <flux:input
                            wire:model.blur="selections.{{ $index }}.event_name"
                            label="Event"
                            autocomplete="off"
                            :placeholder="$selection['teams'] === [] ? 'e.g. Wimbledon outright, or add the teams' : 'Filled in from the teams'"
                        />
                    @endif

                    <div class="flex min-h-6 flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                        @if ($derivedEventNames[$index] !== null)
                            <p class="flex min-w-0 items-baseline gap-1.5 text-muted">
                                <span class="truncate">{{ $derivedEventNames[$index] }}</span>
                                ·
                                <button
                                    type="button"
                                    wire:click="editEventName({{ $index }})"
                                    aria-label="Edit the event name"
                                    class="relative font-medium text-accent-content after:absolute after:-inset-x-2 after:-inset-y-3 hover:underline"
                                >edit</button>
                            </p>
                        @endif

                        <div class="ml-auto flex items-center gap-4">
                            @unless ($showsStart[$index])
                                <button
                                    type="button"
                                    wire:click="addStartTime({{ $index }})"
                                    class="relative flex items-center gap-1 font-medium text-accent-content after:absolute after:-inset-x-2 after:-inset-y-3 hover:underline"
                                ><flux:icon.plus variant="micro" /> Start time</button>
                            @endunless

                            <button
                                type="button"
                                wire:click="toggleSelectionDetails({{ $index }})"
                                aria-expanded="{{ $selection['show_details'] ? 'true' : 'false' }}"
                                aria-label="{{ $selection['show_details'] ? 'Fewer details' : 'More details: competition, market, closing odds' }}"
                                class="relative flex items-center gap-1 font-medium text-accent-content after:absolute after:-inset-x-2 after:-inset-y-3 hover:underline"
                            >
                                {{ $selection['show_details'] ? 'Fewer details' : 'More details' }}
                                @if ($selection['show_details'])
                                    <flux:icon.chevron-up variant="micro" />
                                @else
                                    <flux:icon.chevron-down variant="micro" />
                                @endif
                            </button>
                        </div>
                    </div>

                    @if ($showsStart[$index])
                        <div class="grid grid-cols-[minmax(0,1fr)_7rem] items-start gap-3">
                            <x-date-input wire:model.blur="selections.{{ $index }}.event_starts_date" label="Starts" :format="$dateFormat" />

                            <flux:input
                                id="starts-time-{{ $index }}"
                                wire:model.blur="selections.{{ $index }}.event_starts_time"
                                label="Time"
                                aria-label="Start time (24-hour)"
                                inputmode="numeric"
                                autocomplete="off"
                                maxlength="5"
                                placeholder="HH:MM"
                                data-time-input
                            />
                        </div>
                    @endif

                    @if ($selection['show_details'])
                        <div class="grid grid-cols-2 gap-3">
                            <x-combobox
                                id="competition-{{ $index }}"
                                wire:model="selections.{{ $index }}.competition"
                                label="Competition"
                                list-label="Competitions"
                                search="$wire.suggest('competitions', $wire.selections[{{ $index }}].sport, query)"
                                class="col-span-2"
                            />

                            <flux:input wire:model="selections.{{ $index }}.market" label="Market" list="markets-list" autocomplete="off" />

                            <flux:input
                                wire:model.blur="selections.{{ $index }}.closing_odds"
                                label="Closing odds"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="Add later"
                            />
                        </div>
                    @endif

                    @if ($bet !== null)
                        <div class="flex flex-col gap-2">
                            <div class="flex min-h-6 items-center justify-between gap-3">
                                <span class="text-sm font-medium" id="result-label-{{ $index }}">Result</span>

                                @if ($selection['result'] !== '')
                                    <button
                                        type="button"
                                        wire:click="clearSelectionResult({{ $index }})"
                                        class="relative text-sm font-medium text-accent-content after:absolute after:-inset-x-2 after:-inset-y-3 hover:underline"
                                    >Clear result</button>
                                @endif
                            </div>

                            <div role="group" aria-labelledby="result-label-{{ $index }}" class="grid grid-cols-5 gap-1.5">
                                @foreach ($resultButtons[$index] as $button)
                                    <x-result-button
                                        :button="$button"
                                        wire:key="selection-{{ $index }}-result-{{ $button['result'] }}"
                                        wire:click="setSelectionResult({{ $index }}, '{{ $button['result'] }}')"
                                    />
                                @endforeach
                            </div>

                            <flux:error name="selections.{{ $index }}.result" />
                        </div>
                    @endif
                </section>
            @endforeach

            @if ($isAccumulator)
                <div class="flex flex-col gap-3">
                    @if ($canAddSelection)
                        <button
                            type="button"
                            wire:click="addSelection"
                            class="flex h-12 items-center justify-center gap-1.5 rounded-[14px] border border-dashed border-zinc-300 text-[15px] font-semibold text-accent-content hover:bg-accent-soft dark:border-zinc-600"
                        >
                            <flux:icon.plus variant="mini" /> Add selection
                        </button>
                    @endif

                    <div class="flex items-baseline justify-between gap-3 px-1">
                        <span class="text-sm text-muted">Total odds ({{ count($selections) }} selections)</span>
                        <span class="text-[17px] font-semibold">{{ $totalOdds ?? '—' }}</span>
                    </div>

                    <flux:error name="selections" :deep="false" />
                </div>
            @endif

            <section class="flex flex-col gap-4 rounded-[18px] border border-line bg-surface p-4">
                <div class="flex flex-col gap-2">
                    <flux:input.group label="Stake">
                        <flux:input
                            wire:model.live.debounce.400ms="stake"
                            :loading="false"
                            inputmode="decimal"
                            autocomplete="off"
                            placeholder="0.00"
                            aria-label="Stake"
                            class="text-lg font-semibold"
                        />
                        <flux:input.group.suffix>{{ $bookmaker?->currency->value }}</flux:input.group.suffix>
                    </flux:input.group>

                    <flux:error name="stake" />

                    @if ($stakeInBaseCurrency !== null)
                        <p class="text-sm text-muted">≈ {{ $stakeInBaseCurrency }} at {{ $bookmaker->name }}’s rate {{ $exchange_rate }}</p>
                    @endif
                </div>

                <flux:switch
                    wire:model.live="is_free_bet"
                    label="Free bet"
                    description="Stake isn’t returned or counted as turnover"
                />
            </section>

            <section class="flex flex-col gap-2 rounded-[18px] bg-accent-soft p-4 text-accent-soft-content" aria-live="polite">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="text-sm font-medium">{{ $preview['label'] ?? 'Payout if it wins' }}</span>
                    @if ($preview !== null)
                        <x-money :amount="$preview['payout']" class="text-xl font-semibold" />
                    @else
                        <span class="text-xl font-semibold">—</span>
                    @endif
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <span class="text-sm font-medium">Profit</span>
                    @if ($preview !== null)
                        <x-money :amount="$preview['profit']" class="text-base font-semibold" />
                    @else
                        <span class="text-base font-semibold">—</span>
                    @endif
                </div>
                @if ($preview === null)
                    <p class="text-sm">Enter valid odds and a stake to see the payout.</p>
                @endif
            </section>

            <button
                type="button"
                wire:click="$toggle('showDetails')"
                aria-expanded="{{ $showDetails ? 'true' : 'false' }}"
                class="flex min-h-11 items-center justify-center gap-1.5 rounded-xl text-[15px] font-medium text-accent-content hover:bg-accent-soft"
            >
                {{ $showDetails ? 'Fewer details' : 'More details: tipster, probability, tags, notes…' }}
                @if ($showDetails)
                    <flux:icon.chevron-up variant="mini" />
                @else
                    <flux:icon.chevron-down variant="mini" />
                @endif
            </button>

            @if ($showDetails)
                <section class="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-4">
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input wire:model.blur="tipster" label="Tipster / strategy" list="tipsters-list" autocomplete="off" />

                        @if ($isBaseCurrency)
                            <flux:input label="Exchange rate" value="1" disabled />
                        @else
                            <flux:input
                                wire:model.live.blur="exchange_rate"
                                :loading="false"
                                label="Exchange rate"
                                inputmode="decimal"
                                autocomplete="off"
                                required
                            />
                        @endif
                    </div>

                    @unless ($isBaseCurrency)
                        <p class="text-sm text-muted">1 {{ $bookmaker?->currency->value }} = this many {{ $baseCurrency->value }}. Copied from the bookmaker; change it if this bet got a different rate.</p>
                    @endunless

                    <div class="grid grid-cols-2 items-start gap-3">
                        <div class="flex flex-col gap-2">
                            <flux:input.group label="Probability">
                                <flux:input
                                    wire:model.live.debounce.400ms="probability"
                                    :loading="false"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    placeholder="e.g. 55"
                                    aria-label="Probability"
                                />
                                <flux:input.group.suffix>%</flux:input.group.suffix>
                            </flux:input.group>

                            <flux:error name="probability" />
                        </div>

                        <div class="flex flex-col gap-2">
                            <flux:input.group label="Bet value">
                                @if ($hasProbability)
                                    <flux:input wire:key="bet-value-calculated" :value="$calculatedBetValue ?? ''" placeholder="—" aria-label="Bet value" disabled />
                                @else
                                    <flux:input
                                        wire:key="bet-value-entered"
                                        wire:model.blur="bet_value"
                                        inputmode="decimal"
                                        autocomplete="off"
                                        aria-label="Bet value"
                                    />
                                @endif
                                <flux:input.group.suffix>%</flux:input.group.suffix>
                            </flux:input.group>

                            <flux:error name="bet_value" />
                        </div>
                    </div>

                    <p class="text-sm text-muted">
                        {{ $hasProbability
                            ? 'Bet value = odds × probability. Above 100% means the odds pay more than the chance you give it.'
                            : 'Your estimate of the chance this bet wins. With it, the bet value is calculated as odds × probability; without it, you can enter the bet value yourself.' }}
                    </p>

                    <div class="flex flex-col gap-2">
                        <span class="text-sm font-medium" id="tags-label">Tags</span>

                        @if ($tags !== [])
                            <ul class="flex flex-wrap gap-2" aria-labelledby="tags-label">
                                @foreach ($tags as $tagIndex => $tag)
                                    <li wire:key="tag-{{ $tagIndex }}" class="flex h-9 items-center gap-1 rounded-full bg-accent-soft pr-1 pl-3 text-sm font-medium text-accent-soft-content">
                                        {{ $tag }}
                                        <button
                                            type="button"
                                            wire:click="removeTag({{ $tagIndex }})"
                                            aria-label="Remove {{ $tag }}"
                                            class="relative flex size-7 items-center justify-center rounded-full after:absolute after:-inset-2 hover:bg-accent/15"
                                        >
                                            <flux:icon.x-mark variant="micro" />
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <div class="flex gap-2">
                            <flux:input
                                wire:model="tag_name"
                                wire:keydown.enter.prevent="addTag"
                                aria-labelledby="tags-label"
                                list="tags-list"
                                autocomplete="off"
                                placeholder="Type a tag, then Add"
                                class="flex-1"
                            />
                            <flux:button wire:click="addTag" icon="plus">Add</flux:button>
                        </div>

                        <flux:error name="tags" class="mt-0" />
                    </div>

                    <flux:textarea wire:model="notes" label="Notes" rows="3" placeholder="Why you took it, team news…" />
                </section>
            @endif

            <div class="sticky bottom-0 -mx-5 border-t border-line bg-canvas px-5 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:mx-0 sm:px-0 lg:border-t-0">
                @if ($bet === null)
                    <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-2">
                        <flux:button wire:click="saveAndAddAnother" class="h-12 px-4 text-[15px]">Save and add another</flux:button>
                        <flux:button type="submit" variant="primary" class="h-12 w-full text-base">Save bet</flux:button>
                    </div>
                @else
                    <flux:button type="submit" variant="primary" class="h-12 w-full text-base">Save changes</flux:button>
                @endif
            </div>
        </form>

        <datalist id="sports-list">
            @foreach ($suggestions['sports'] as $name)
                <option value="{{ $name }}"></option>
            @endforeach
        </datalist>
        <datalist id="markets-list">
            @foreach ($suggestions['markets'] as $name)
                <option value="{{ $name }}"></option>
            @endforeach
        </datalist>
        <datalist id="tipsters-list">
            @foreach ($suggestions['tipsters'] as $name)
                <option value="{{ $name }}"></option>
            @endforeach
        </datalist>
        <datalist id="tags-list">
            @foreach ($suggestions['tags'] as $name)
                <option value="{{ $name }}"></option>
            @endforeach
        </datalist>
    @endif
</div>
