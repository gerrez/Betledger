<div class="flex flex-col gap-5">
    <x-page-heading title="Bankroll" description="Deposits, withdrawals, transfers and the balance of each account." class="mb-0" />

    @if ($status !== null)
        <flux:callout variant="success" icon="check-circle" :heading="$status" />
    @endif

    @if ($groups === [])
        <section class="rounded-[20px] border border-line bg-surface p-5">
            <p class="text-[15px] font-medium">No accounts yet</p>
            <p class="mt-1 text-sm text-muted">Add the bookmakers you bet with, and any wallets or virtual accounts, then record your deposits, withdrawals and transfers here.</p>

            <flux:button :href="route('accounts.index')" wire:navigate variant="primary" class="mt-4 max-lg:h-11">Go to accounts</flux:button>
        </section>
    @else
        <section aria-labelledby="bankroll-total" class="flex flex-col gap-4 rounded-[20px] bg-surface p-5 shadow-[0_1px_2px_rgba(22,21,31,0.04),0_6px_20px_rgba(22,21,31,0.05)] dark:border dark:border-line">
            <div class="flex flex-col gap-1">
                <h2 id="bankroll-total" class="text-sm text-muted">Total balance · {{ $baseCurrency->value }}</h2>
                <x-money :amount="$total->balance" class="text-[38px] leading-tight font-semibold tracking-tight {{ $total->balanceTone === 'loss' ? 'text-loss' : '' }}" />

                @if ($bankroll->leavesAccountsOut())
                    <p class="text-[13px] text-muted">Leaves out the accounts marked “Not in total”.</p>
                @endif
            </div>

            @include('livewire.bankroll.tiles', ['figures' => $total, 'showsProfit' => true])

            @unless ($bankroll->hasActivity())
                <p class="text-sm text-muted">Add your first deposit: open an account below to start tracking its balance.</p>
            @endunless
        </section>

        @foreach ($groups as $group)
            <section wire:key="group-{{ $group['type']->value }}" aria-labelledby="group-{{ $group['type']->value }}" class="flex flex-col gap-3">
                <h2 id="group-{{ $group['type']->value }}" class="text-sm font-medium text-muted">{{ $group['type']->pluralLabel() }}</h2>

                <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
                    @foreach ($group['entries'] as $entry)
                        {{-- Alpine opens and closes the row; wire:ignore.self keeps a re-render from closing it again. --}}
                        <section wire:key="bankroll-{{ $entry['row']->bookmakerId }}" x-data="{ open: @js($entry['isExpanded']) }" aria-labelledby="bookmaker-{{ $entry['row']->bookmakerId }}" class="rounded-[20px] border border-line bg-surface">
                            <h3>
                                <button
                                    type="button"
                                    wire:ignore.self
                                    x-on:click="open = ! open"
                                    x-bind:aria-expanded="open ? 'true' : 'false'"
                                    aria-expanded="{{ $entry['isExpanded'] ? 'true' : 'false' }}"
                                    aria-controls="account-{{ $entry['row']->bookmakerId }}"
                                    class="flex w-full items-center gap-3 rounded-[20px] p-4 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                                >
                                    <span class="flex min-w-0 grow flex-col gap-0.5">
                                        <span id="bookmaker-{{ $entry['row']->bookmakerId }}" @class(['text-[17px] font-semibold break-words', 'text-muted' => ! $entry['row']->isActive])>
                                            {{ $entry['row']->name }}@unless ($entry['row']->isActive) <span class="font-medium">(inactive)</span>@endunless
                                        </span>
                                        <span class="flex flex-wrap items-center gap-2">
                                            <span class="text-[13px] text-muted">{{ $entry['row']->figures->currency->value }}</span>

                                            @unless ($entry['row']->countsInTotal)
                                                <flux:badge size="sm">Not in total</flux:badge>
                                            @endunless
                                        </span>
                                    </span>

                                    <span class="flex shrink-0 flex-col items-end gap-0.5">
                                        <span><span class="sr-only">Balance </span><x-money :amount="$entry['figures']->balance" class="text-[17px] font-semibold tracking-tight {{ $entry['figures']->balanceTone === 'loss' ? 'text-loss' : '' }}" /></span>
                                        @if ($entry['row']->type->holdsBets())
                                            <span class="text-[13px] text-muted">Profit <x-money :amount="$entry['figures']->profit" class="font-semibold" /></span>
                                        @endif
                                    </span>

                                    <flux:icon.chevron-down variant="mini" class="shrink-0 text-muted" x-bind:class="open && 'rotate-180'" />
                                </button>
                                </h3>

                            <div id="account-{{ $entry['row']->bookmakerId }}" wire:ignore.self x-show="open" @unless ($entry['isExpanded']) style="display: none" @endunless class="flex flex-col gap-4 px-4 pb-4">
                            @if ($entry['row']->inBaseCurrency)
                                <p class="text-[13px] text-muted">Bets in more than one currency, shown in {{ $baseCurrency->value }}.</p>
                            @endif

                            @if ($entry['row']->type->holdsBets())
                                @include('livewire.bankroll.tiles', ['figures' => $entry['figures'], 'showsProfit' => false])
                            @endif

                            <p class="text-[13px] text-muted tabular-nums">
                                Deposited {{ $entry['deposited']->text }} · Withdrawn {{ $entry['withdrawn']->text }}
                                @if ($entry['transfers'] !== null)
                                    <br>{{ $entry['transfers'] }}
                                @endif
                            </p>

                            <div class="flex flex-wrap gap-2">
                                @if ($entry['row']->isActive)
                                    <flux:button size="sm" icon="plus" class="max-lg:h-11" wire:click="addTransaction({{ $entry['row']->bookmakerId }}, 'deposit')">Add deposit</flux:button>
                                    <flux:button size="sm" icon="minus" class="max-lg:h-11" wire:click="addTransaction({{ $entry['row']->bookmakerId }}, 'withdrawal')">Add withdrawal</flux:button>

                                    @if ($canTransfer)
                                        <flux:button size="sm" icon="arrows-right-left" class="max-lg:h-11" wire:click="addTransfer({{ $entry['row']->bookmakerId }})">Transfer</flux:button>
                                    @endif
                                @endif

                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    class="max-lg:h-11"
                                    :icon-trailing="$entry['isExpanded'] ? 'chevron-up' : 'chevron-down'"
                                    aria-expanded="{{ $entry['isExpanded'] ? 'true' : 'false' }}"
                                    aria-controls="transactions-{{ $entry['row']->bookmakerId }}"
                                    wire:click="toggleTransactions({{ $entry['row']->bookmakerId }})"
                                >Transactions</flux:button>
                            </div>

                            @if ($entry['isExpanded'])
                                <div id="transactions-{{ $entry['row']->bookmakerId }}">
                                    @if ($entries === [])
                                        <p class="text-sm text-muted">No deposits, withdrawals or transfers yet.</p>
                                    @else
                                        <ul class="divide-y divide-line border-t border-line">
                                            @foreach ($entries as $item)
                                                <li wire:key="{{ $item['key'] }}" class="flex flex-col gap-1 py-3">
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div class="flex min-w-0 flex-col gap-0.5">
                                                            <span class="text-[15px] font-medium break-words">{{ $item['label'] }}</span>
                                                            <span class="text-[13px] break-words text-muted">{{ $item['meta'] }}</span>
                                                        </div>

                                                        <x-money :amount="$item['amount']" class="shrink-0 text-[15px] font-semibold" />
                                                    </div>

                                                    <div class="-ms-3 flex gap-1">
                                                        <flux:button size="sm" variant="ghost" class="max-lg:h-11" wire:click="{{ $item['edit'] }}">Edit</flux:button>
                                                        <flux:button
                                                            size="sm"
                                                            variant="ghost"
                                                            class="max-lg:h-11"
                                                            wire:click="{{ $item['delete'] }}"
                                                            data-confirm="{{ $item['confirmBody'] }}"
                                                            data-confirm-title="{{ $item['confirmTitle'] }}"
                                                            data-confirm-button="Delete"
                                                            data-confirm-danger
                                                        >Delete</flux:button>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif
                            </div>
                        </section>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif

    <flux:modal wire:model.self="showForm" class="w-full md:w-[28rem]">
        <form wire:submit="save" novalidate class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? 'Add transaction' : 'Edit transaction' }}</flux:heading>

            @if ($editingId === null)
                <x-select wire:model.live="bookmaker_id" label="Account">
                    @foreach ($activeAccounts as $option)
                        <x-select.option :value="(string) $option->id" wire:key="bookmaker-option-{{ $option->id }}">{{ $option->nameWithCurrency() }}</x-select.option>
                    @endforeach
                </x-select>
            @else
                <flux:input label="Account" :value="$editingBookmaker?->nameWithCurrency()" disabled />
            @endif

            <flux:radio.group wire:model="type" label="Type">
                @foreach ($types as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" />
                @endforeach
            </flux:radio.group>

            <flux:field>
                <flux:label>Amount</flux:label>
                <flux:input.group>
                    <flux:input wire:model="amount" inputmode="decimal" autocomplete="off" required />
                    @if ($transactionCurrency !== null)
                        <flux:input.group.suffix>{{ $transactionCurrency->value }}</flux:input.group.suffix>
                    @endif
                </flux:input.group>
                <flux:error name="amount" />
            </flux:field>

            <x-date-input wire:model="occurred_on" label="Date" :format="$dateFormat" :max="$today" required />

            <flux:input wire:model="note" label="Note" description="Optional, e.g. a bonus or the payment method." maxlength="255" autocomplete="off" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model.self="showTransferForm" class="w-full md:w-[28rem]">
        <form wire:submit="saveTransfer" novalidate class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ $editingTransferId === null ? 'Add transfer' : 'Edit transfer' }}</flux:heading>
                <flux:text>Money you move between two of your accounts. Use deposits and withdrawals for money from or to outside BetLedger.</flux:text>
            </div>

            @if ($editingTransferId === null)
                @foreach (['from_id' => 'From', 'to_id' => 'To'] as $field => $label)
                    <x-select wire:model.live="transfer.{{ $field }}" :label="$label">
                        @foreach ($activeAccountsByType as $accountGroup)
                            <x-select.group :heading="$accountGroup['type']->pluralLabel()" wire:key="{{ $field }}-group-{{ $accountGroup['type']->value }}">
                                @foreach ($accountGroup['items'] as $option)
                                    <x-select.option :value="(string) $option->id" wire:key="{{ $field }}-option-{{ $option->id }}">{{ $option->nameWithCurrency() }}</x-select.option>
                                @endforeach
                            </x-select.group>
                        @endforeach
                    </x-select>
                @endforeach
            @else
                <flux:input label="From" :value="$transferFrom?->nameWithCurrency()" disabled />
                <flux:input label="To" :value="$transferTo?->nameWithCurrency()" disabled />
            @endif

            @if ($transferInTwoCurrencies)
                <flux:input wire:model="transfer.amount_out" :label="'Amount sent ('.$transferFrom->currency->value.')'" inputmode="decimal" autocomplete="off" required />
                <flux:input wire:model="transfer.amount_in" :label="'Amount received ('.$transferTo->currency->value.')'" description="As the receiving account shows it, after any exchange and fees." inputmode="decimal" autocomplete="off" required />
            @else
                <flux:input wire:model="transfer.amount_out" :label="$transferFrom === null ? 'Amount' : 'Amount ('.$transferFrom->currency->value.')'" inputmode="decimal" autocomplete="off" required />
            @endif

            <x-date-input wire:model="transfer.occurred_on" label="Date" :format="$dateFormat" :max="$today" required />

            <flux:input wire:model="transfer.note" label="Note" description="Optional." maxlength="255" autocomplete="off" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
