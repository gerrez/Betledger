<div class="mx-auto flex max-w-xl flex-col gap-4">
    <header class="flex items-center gap-2">
        <a
            href="{{ $backUrl }}"
            wire:navigate
            aria-label="{{ $backLabel }}"
            class="flex size-11 shrink-0 items-center justify-center rounded-[14px] border border-line bg-surface text-ink hover:bg-canvas"
        >
            <flux:icon.chevron-left variant="mini" />
        </a>

        <h1 class="min-w-0 flex-1 text-center text-xl font-semibold break-words">{{ $detail->title }}</h1>

        <a
            href="{{ $editUrl }}"
            wire:navigate
            class="flex h-11 shrink-0 items-center rounded-[14px] border border-line bg-surface px-3.5 text-[15px] font-medium text-accent-content hover:bg-canvas"
        >Edit</a>
    </header>

    <x-feedback-banner :feedback="$feedback" />

    <section class="flex flex-col gap-2 rounded-[20px] bg-surface p-5 shadow-[0_1px_2px_rgba(22,21,31,0.04),0_6px_20px_rgba(22,21,31,0.05)] dark:border dark:border-line">
        <div class="flex flex-wrap gap-2">
            @if ($detail->result !== null)
                <x-result-chip :label="$detail->result['chip']" :tone="$detail->result['profit']->tone" />
            @else
                <span class="rounded-full bg-accent-soft px-2.5 py-1 text-xs font-semibold text-accent-soft-content">Open</span>
            @endif

            @if ($detail->isFreeBet)
                <span class="rounded-full bg-accent-soft px-2.5 py-1 text-xs font-semibold text-accent-soft-content">FREE BET</span>
            @endif
        </div>

        @if ($detail->result !== null)
            <div class="flex flex-wrap items-baseline gap-x-2">
                <x-money :amount="$detail->result['profit']" class="text-4xl font-semibold tracking-tight" />
            </div>

            <span class="text-sm text-muted">
                Payout {{ $detail->result['payout']->text }} ·
                @if ($detail->isCashedOut)
                    cashed out
                @elseif ($detail->result['isManual'])
                    <span class="font-semibold text-accent-soft-content">entered manually</span>
                @else
                    calculated
                @endif
            </span>
        @elseif ($detail->potential !== null)
            <x-money :amount="$detail->potential['payout']" class="text-4xl font-semibold tracking-tight" />
            <span class="text-sm text-muted">
                Payout if {{ $detail->isAccumulator ? 'every open selection wins' : 'it wins' }} · profit {{ $detail->potential['profit']->text }}
            </span>

            @if ($editingSettledAt)
                <div class="mt-1 flex flex-col gap-2">
                    <x-settled-at-fields :format="$dateFormat" />

                    <p class="text-sm text-muted">Set these, then choose the result. Left empty, the bet is settled now.</p>

                    <button
                        type="button"
                        wire:click="closeSettlementDate"
                        class="h-11 self-start text-sm font-medium text-accent-content hover:underline"
                    >Settle now instead</button>
                </div>
            @elseif (! $editingCashOut)
                <button
                    type="button"
                    wire:click="editSettlementDate"
                    class="-mb-2 h-11 self-start text-sm font-medium text-accent-content hover:underline"
                >Set an earlier settled date</button>
            @endif
        @endif
    </section>

    @foreach ($detail->selections as $selection)
        <section wire:key="selection-{{ $selection['id'] }}" class="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-4">
            <div class="flex items-start gap-3">
                <div class="flex min-w-0 grow flex-col gap-0.5">
                    <span class="text-base font-semibold">{{ $selection['pick'] }}</span>
                    <span class="text-[13px] text-muted">{{ $selection['meta'] }}</span>
                    @if ($selection['startsAt'] !== null)
                        <span class="text-[13px] text-muted">Starts {{ $selection['startsAt'] }}</span>
                    @endif
                    @if ($selection['startsIn'] !== null)
                        <span class="mt-1 flex items-center gap-1 self-start rounded-full bg-accent-soft py-1 pr-2.5 pl-2 text-xs font-semibold text-accent-soft-content">
                            <flux:icon.clock variant="micro" />
                            {{ $selection['startsIn'] }}
                        </span>
                    @endif
                </div>

                <span class="shrink-0 text-base font-semibold">{{ $selection['odds'] }}</span>
            </div>

            @if ($editingClosingOddsFor === $selection['id'])
                <form wire:submit="saveClosingOdds" novalidate class="flex flex-col gap-2.5 rounded-xl bg-canvas p-3">
                    <flux:field>
                        <flux:label>Closing odds</flux:label>
                        <flux:input wire:model="closingOdds" inputmode="decimal" autocomplete="off" autofocus />
                        <flux:error name="closingOdds" />
                        <flux:description>The last odds before the event started, for CLV.</flux:description>
                    </flux:field>

                    <div class="grid grid-cols-2 gap-2.5">
                        <flux:button wire:click="cancelClosingOdds" class="h-12!">Cancel</flux:button>
                        <flux:button type="submit" variant="primary" class="h-12!">Save</flux:button>
                    </div>

                    @if ($selection['closingOdds'] !== null)
                        <button
                            type="button"
                            wire:click="clearClosingOdds"
                            class="h-11 self-start text-sm font-medium text-loss hover:underline"
                        >Remove closing odds</button>
                    @endif
                </form>
            @elseif ($selection['closingOdds'] !== null)
                <div class="flex items-center justify-between gap-3 rounded-xl bg-canvas px-3 py-2.5 text-sm">
                    <span class="text-muted">Closing odds {{ $selection['closingOdds'] }}</span>
                    <span @class([
                        'font-semibold',
                        'text-profit' => $selection['clv']['tone'] === 'profit',
                        'text-loss' => $selection['clv']['tone'] === 'loss',
                    ])>{{ $selection['clv']['label'] }}</span>
                </div>
            @endif

            <div role="group" aria-label="Result of {{ $selection['pick'] }}" class="grid grid-cols-5 gap-1.5">
                @foreach ($selection['buttons'] as $button)
                    <x-result-button
                        :button="$button"
                        wire:key="selection-{{ $selection['id'] }}-result-{{ $button['result'] }}"
                        wire:click="setResult({{ $selection['id'] }}, '{{ $button['result'] }}')"
                        :confirm="$detail->confirmResultChange"
                    />
                @endforeach
            </div>

            @if ($selection['hasResult'] || $editingClosingOddsFor !== $selection['id'])
                <div class="flex flex-wrap items-center justify-between gap-x-4">
                    @if ($selection['hasResult'])
                        <button
                            type="button"
                            wire:click="clearResult({{ $selection['id'] }})"
                            @if ($detail->confirmResultChange !== null) data-confirm="{{ $detail->confirmResultChange }}" data-confirm-title="Replace your payout?" data-confirm-button="Clear result" @endif
                            class="h-11 text-sm font-medium text-accent-content hover:underline"
                        >Clear result</button>
                    @endif

                    @if ($editingClosingOddsFor !== $selection['id'])
                        <button
                            type="button"
                            wire:click="editClosingOdds({{ $selection['id'] }})"
                            class="h-11 text-sm font-medium text-accent-content hover:underline"
                        >{{ $selection['closingOdds'] === null ? 'Add closing odds' : 'Change closing odds' }}</button>
                    @endif
                </div>
            @endif
        </section>
    @endforeach

    @if ($detail->partialCashOuts !== [])
        <section class="flex flex-col gap-2 rounded-[18px] border border-line bg-surface p-4">
            <h2 class="text-base font-semibold">Partly cashed out</h2>

            <ul class="flex flex-col">
                @foreach ($detail->partialCashOuts as $part)
                    <li wire:key="partial-cash-out-{{ $loop->index }}" class="flex flex-wrap justify-between gap-x-4 border-b border-line py-2 text-sm last:border-b-0">
                        <span class="text-muted">{{ $part['at'] }}</span>
                        <span class="font-medium">{{ $part['amount']->text }} for {{ $part['stake']->text }} of the stake</span>
                    </li>
                @endforeach
            </ul>

            <span class="text-sm text-muted">@if ($detail->isCashedOut)
                    {{ $detail->stakeOn }} of the stake was still on until the cash out.
                @elseif ($detail->result !== null)
                    {{ $detail->stakeOn }} of the stake stayed on and was settled by the results.
                @else
                    {{ $detail->stakeOn }} of the stake is still on.
                @endif</span>

            @unless ($detail->isCashedOut)
                <button
                    type="button"
                    wire:click="undoPartialCashOut"
                    data-confirm="Its stake goes back on, and the amount is no longer counted."
                    data-confirm-title="Undo the last partial cash out?"
                    data-confirm-button="Undo"
                    class="h-11 self-start text-sm font-medium text-accent-content hover:underline"
                >Undo last partial cash out</button>
            @endunless
        </section>
    @endif

    @if ($detail->result === null || $detail->isCashedOut)
        <section class="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-4">
            @if ($editingCashOut)
                <form wire:submit="saveCashOut" novalidate class="flex flex-col gap-2.5">
                    <flux:field>
                        <flux:label>Cash-out amount</flux:label>
                        <flux:input.group>
                            <flux:input wire:model="cashOutAmount" inputmode="decimal" autocomplete="off" autofocus />
                            <flux:input.group.suffix>{{ $detail->currency }}</flux:input.group.suffix>
                        </flux:input.group>
                        <flux:error name="cashOutAmount" />
                        <flux:description>
                            @if ($detail->stakeOn !== null)
                                What the bookmaker paid you for the {{ $detail->stakeOn }} still on. The bet pays this plus the amounts you already took; results you set later don't change it.
                            @else
                                What the bookmaker paid you. The bet is settled with this payout; results you set later don't change it.
                            @endif
                        </flux:description>
                    </flux:field>

                    @unless ($detail->isCashedOut)
                        <x-settled-at-fields :format="$dateFormat" />

                        <p class="text-sm text-muted">Optional. Left empty, it is now.</p>
                    @endunless

                    <div class="grid grid-cols-2 gap-2.5">
                        <flux:button wire:click="cancelCashOut" class="h-12!">Cancel</flux:button>
                        <flux:button type="submit" variant="primary" class="h-12!">{{ $detail->isCashedOut ? 'Save amount' : 'Cash out' }}</flux:button>
                    </div>
                </form>
            @elseif ($editingPartialCashOut)
                <form wire:submit="savePartialCashOut" novalidate class="flex flex-col gap-2.5">
                    <flux:field>
                        <flux:label>Amount taken</flux:label>
                        <flux:input.group>
                            <flux:input wire:model="partialAmount" inputmode="decimal" autocomplete="off" autofocus />
                            <flux:input.group.suffix>{{ $detail->currency }}</flux:input.group.suffix>
                        </flux:input.group>
                        <flux:error name="partialAmount" />
                        <flux:description>What the bookmaker paid you for the part you cashed out.</flux:description>
                    </flux:field>

                    <flux:field>
                        <flux:label>Stake still on</flux:label>
                        <flux:input.group>
                            <flux:input wire:model="remainingStake" inputmode="decimal" autocomplete="off" />
                            <flux:input.group.suffix>{{ $detail->currency }}</flux:input.group.suffix>
                        </flux:input.group>
                        <flux:error name="remainingStake" />
                        <flux:description>As the bookmaker shows it. It settles by the results.</flux:description>
                    </flux:field>

                    <div class="grid grid-cols-2 gap-2.5">
                        <flux:button wire:click="cancelPartialCashOut" class="h-12!">Cancel</flux:button>
                        <flux:button type="submit" variant="primary" class="h-12!">Cash out part</flux:button>
                    </div>
                </form>
            @elseif ($detail->isCashedOut)
                <span class="text-sm text-muted">
                    @if ($detail->stakeOn !== null)
                        Cashed out the rest for {{ $detail->cashOutAmount }}, a payout of {{ $detail->result['payout']->text ?? '' }} in all. Results you set don't change it.
                    @else
                        Cashed out for {{ $detail->result['payout']->text ?? '' }}. Results you set don't change the payout.
                    @endif
                </span>

                <div class="flex flex-wrap items-center justify-between gap-x-4">
                    <button
                        type="button"
                        wire:click="editCashOut"
                        class="h-11 text-sm font-medium text-accent-content hover:underline"
                    >Change amount</button>

                    <button
                        type="button"
                        wire:click="undoCashOut"
                        data-confirm="The bet goes back to being settled by its results, or open until they settle it."
                        data-confirm-title="Undo the cash out?"
                        data-confirm-button="Undo cash out"
                        class="h-11 text-sm font-medium text-accent-content hover:underline"
                    >Undo cash out</button>
                </div>
            @else
                <div class="grid grid-cols-2 gap-2.5">
                    <button
                        type="button"
                        wire:click="editCashOut"
                        class="h-12 rounded-xl border border-dashed border-zinc-300 bg-surface text-[15px] font-medium text-ink hover:border-accent dark:border-zinc-600"
                    >{{ $detail->stakeOn === null ? 'Cash out' : 'Cash out the rest' }}</button>

                    <button
                        type="button"
                        wire:click="editPartialCashOut"
                        class="h-12 rounded-xl border border-dashed border-zinc-300 bg-surface text-[15px] font-medium text-ink hover:border-accent dark:border-zinc-600"
                    >Cash out part</button>
                </div>
            @endif
        </section>
    @else
        <section class="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-4">
            @if ($editingPayout)
                <form wire:submit="savePayout" novalidate class="flex flex-col gap-2.5">
                    <flux:field>
                        <flux:label>Amount actually paid</flux:label>
                        <flux:input.group>
                            <flux:input wire:model="payout" inputmode="decimal" autocomplete="off" autofocus />
                            <flux:input.group.suffix>{{ $detail->currency }}</flux:input.group.suffix>
                        </flux:input.group>
                        <flux:error name="payout" />
                        <flux:description>Calculated: {{ $detail->result['calculatedPayout']->text }}. Changing a result later replaces this amount.</flux:description>
                    </flux:field>

                    <div class="grid grid-cols-2 gap-2.5">
                        <flux:button wire:click="cancelPayout" class="h-12!">Cancel</flux:button>
                        <flux:button type="submit" variant="primary" class="h-12!">Save amount</flux:button>
                    </div>
                </form>
            @elseif ($detail->result['isManual'])
                <div class="flex items-center gap-3">
                    <span class="grow text-sm text-muted">Payout entered manually (calculated {{ $detail->result['calculatedPayout']->text }})</span>
                    <flux:button size="sm" wire:click="useCalculatedPayout" class="h-11! shrink-0">Use calculated</flux:button>
                </div>
            @else
                <button
                    type="button"
                    wire:click="editPayout"
                    class="h-12 rounded-xl border border-dashed border-zinc-300 bg-surface text-[15px] font-medium text-ink hover:border-accent dark:border-zinc-600"
                >Bookmaker paid a different amount?</button>
            @endif
        </section>
    @endif

    <dl class="flex flex-col rounded-[18px] border border-line bg-surface px-4 py-1">
        @foreach ($detail->facts as $fact)
            <div wire:key="fact-{{ $loop->index }}" class="flex justify-between gap-4 border-b border-line py-3 last:border-b-0">
                <dt class="text-sm text-muted">{{ $fact['label'] }}</dt>
                <dd class="text-right text-sm font-medium">
                    @if ($fact['isEditable'] ?? false)
                        <a
                            href="{{ $editUrl }}"
                            wire:navigate
                            aria-label="{{ $fact['label'] }} {{ $fact['value'] }}, change"
                            class="relative inline-flex items-center gap-1 text-accent-content after:absolute after:-inset-x-2 after:-inset-y-3 hover:underline"
                        >{{ $fact['value'] }} <flux:icon.pencil-square variant="micro" /></a>
                    @else
                        {{ $fact['value'] }}
                    @endif
                </dd>
            </div>
        @endforeach

        @if ($detail->clv !== null)
            <div class="flex justify-between gap-4 border-b border-line py-3 last:border-b-0">
                <dt class="text-sm text-muted">CLV</dt>
                <dd @class([
                    'text-right text-sm font-semibold',
                    'text-profit' => $detail->clv['tone'] === 'profit',
                    'text-loss' => $detail->clv['tone'] === 'loss',
                ])>{{ $detail->clv['percent'] }}</dd>
            </div>
        @endif

        @if ($detail->notes !== null && $detail->notes !== '')
            <div class="flex flex-col gap-1 py-3">
                <dt class="text-sm text-muted">Notes</dt>
                <dd class="whitespace-pre-line text-sm leading-relaxed">{{ $detail->notes }}</dd>
            </div>
        @endif
    </dl>

    <a
        href="{{ route('bets.create', ['from' => $bet]) }}"
        wire:navigate
        class="flex h-12 items-center justify-center rounded-xl border border-line bg-surface text-[15px] font-medium text-ink hover:bg-canvas"
    >Duplicate bet</a>

    <button
        type="button"
        wire:click="delete"
        data-confirm="You can restore it from Settings for {{ \App\Models\Bet::DAYS_KEPT_DELETED }} days."
        data-confirm-title="Delete this bet?"
        data-confirm-button="Delete bet"
        data-confirm-danger
        class="h-12 rounded-xl border border-loss/30 bg-surface text-[15px] font-medium text-loss hover:bg-loss-soft"
    >Delete bet</button>
</div>
