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
                <span @class([
                    'text-[38px] leading-tight font-semibold tracking-tight tabular-nums',
                    'text-loss' => $total->balanceTone === 'loss',
                ])>{{ $total->balance }}</span>

                @if ($bankroll->leavesAccountsOut())
                    <p class="text-[13px] text-muted">Leaves out the accounts marked “Not in total”.</p>
                @endif
            </div>

            @include('livewire.bankroll.tiles', ['figures' => $total])

            @unless ($bankroll->hasActivity())
                <p class="text-sm text-muted">Add your first deposit at an account below to start tracking its balance.</p>
            @endunless
        </section>

        @foreach ($groups as $group)
            <section wire:key="group-{{ $group['type']->value }}" aria-labelledby="group-{{ $group['type']->value }}" class="flex flex-col gap-3">
                <h2 id="group-{{ $group['type']->value }}" class="text-sm font-medium text-muted">{{ $group['type']->pluralLabel() }}</h2>

                <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
                    @foreach ($group['entries'] as $entry)
                        <section wire:key="bankroll-{{ $entry['row']->bookmakerId }}" aria-labelledby="bookmaker-{{ $entry['row']->bookmakerId }}" class="flex flex-col gap-4 rounded-[20px] border border-line bg-surface p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 flex-col gap-0.5">
                                    <h3 id="bookmaker-{{ $entry['row']->bookmakerId }}" @class(['truncate text-[17px] font-semibold', 'text-muted' => ! $entry['row']->isActive])>
                                        {{ $entry['row']->name }}@unless ($entry['row']->isActive) <span class="font-medium">(inactive)</span>@endunless
                                    </h3>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-[13px] text-muted">{{ $entry['row']->figures->currency->value }}</span>

                                        @unless ($entry['row']->countsInTotal)
                                            <flux:badge size="sm">Not in total</flux:badge>
                                        @endunless
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-0.5">
                                    <span class="text-[13px] text-muted">Balance</span>
                                    <span @class([
                                        'text-[22px] font-semibold tracking-tight tabular-nums',
                                        'text-loss' => $entry['figures']->balanceTone === 'loss',
                                    ])>{{ $entry['figures']->balance }}</span>
                                </div>
                            </div>

                            @if ($entry['row']->inBaseCurrency)
                                <p class="text-[13px] text-muted">Bets in more than one currency, shown in {{ $baseCurrency->value }}.</p>
                            @endif

                            @if ($entry['row']->type->holdsBets())
                                @include('livewire.bankroll.tiles', ['figures' => $entry['figures']])
                            @endif

                            <p class="text-[13px] text-muted tabular-nums">
                                Deposited {{ $entry['deposited'] }} · Withdrawn {{ $entry['withdrawn'] }}
                                @if ($entry['transfers'] !== null)
                                    <br>{{ $entry['transfers'] }}
                                @endif
                            </p>

                            <div class="flex flex-wrap gap-2">
                                @if ($entry['row']->isActive)
                                    <flux:button size="sm" icon="plus" class="max-lg:h-11" wire:click="addTransaction({{ $entry['row']->bookmakerId }}, 'deposit')">Add deposit</flux:button>
                                    <flux:button size="sm" icon="minus" class="max-lg:h-11" wire:click="addTransaction({{ $entry['row']->bookmakerId }}, 'withdrawal')">Add withdrawal</flux:button>

                                    @if ($activeAccounts->count() > 1)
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

                            @if ($entry['isExpanded'] && $entries !== null)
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

                                                        <span class="shrink-0 text-[15px] font-semibold tabular-nums">{{ $item['amount'] }}</span>
                                                    </div>

                                                    <div class="-ms-3 flex gap-1">
                                                        @if ($item['isTransfer'])
                                                            <flux:button size="sm" variant="ghost" class="max-lg:h-11" wire:click="editTransfer({{ $item['id'] }})">Edit</flux:button>
                                                            <flux:button
                                                                size="sm"
                                                                variant="ghost"
                                                                class="max-lg:h-11"
                                                                wire:click="deleteTransfer({{ $item['id'] }})"
                                                                data-confirm="Both accounts’ balances are recalculated without it. This can’t be undone."
                                                                data-confirm-title="Delete this transfer?"
                                                                data-confirm-button="Delete"
                                                                data-confirm-danger
                                                            >Delete</flux:button>
                                                        @else
                                                            <flux:button size="sm" variant="ghost" class="max-lg:h-11" wire:click="editTransaction({{ $item['id'] }})">Edit</flux:button>
                                                            <flux:button
                                                                size="sm"
                                                                variant="ghost"
                                                                class="max-lg:h-11"
                                                                wire:click="deleteTransaction({{ $item['id'] }})"
                                                                data-confirm="The balance is recalculated without it. This can’t be undone."
                                                                data-confirm-title="Delete this {{ mb_strtolower($item['label']) }}?"
                                                                data-confirm-button="Delete"
                                                                data-confirm-danger
                                                            >Delete</flux:button>
                                                        @endif
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif

    <flux:modal wire:model.self="showForm" class="w-full md:w-[28rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? 'Add transaction' : 'Edit transaction' }}</flux:heading>

            @if ($editingId === null)
                <x-select wire:model="bookmaker_id" label="Account">
                    @foreach ($activeAccounts as $option)
                        <x-select.option :value="(string) $option->id" wire:key="bookmaker-option-{{ $option->id }}">{{ $option->name }} ({{ $option->currency->value }})</x-select.option>
                    @endforeach
                </x-select>
                <flux:error name="bookmaker_id" />
            @else
                <flux:input label="Account" :value="$editingBookmaker === null ? '' : $editingBookmaker->name.' ('.$editingBookmaker->currency->value.')'" disabled />
            @endif

            <flux:radio.group wire:model="type" label="Type">
                @foreach ($types as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" />
                @endforeach
            </flux:radio.group>

            <flux:input wire:model="amount" label="Amount" inputmode="decimal" autocomplete="off" required />

            <flux:input wire:model="occurred_on" label="Date" type="date" :max="$today" required />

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
        <form wire:submit="saveTransfer" class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ $editingTransferId === null ? 'Add transfer' : 'Edit transfer' }}</flux:heading>
                <flux:text>Money you move between two of your accounts. Use deposits and withdrawals for money from or to outside BetLedger.</flux:text>
            </div>

            @if ($editingTransferId === null)
                <x-select wire:model.live="transfer.from_id" label="From">
                    @foreach ($activeAccountsByType as $accountGroup)
                        <x-select.group :heading="$accountGroup['type']->pluralLabel()" wire:key="from-group-{{ $accountGroup['type']->value }}">
                            @foreach ($accountGroup['accounts'] as $option)
                                <x-select.option :value="(string) $option->id" wire:key="from-option-{{ $option->id }}">{{ $option->name }} ({{ $option->currency->value }})</x-select.option>
                            @endforeach
                        </x-select.group>
                    @endforeach
                </x-select>
                <flux:error name="transfer.from_id" />

                <x-select wire:model.live="transfer.to_id" label="To">
                    @foreach ($activeAccountsByType as $accountGroup)
                        <x-select.group :heading="$accountGroup['type']->pluralLabel()" wire:key="to-group-{{ $accountGroup['type']->value }}">
                            @foreach ($accountGroup['accounts'] as $option)
                                <x-select.option :value="(string) $option->id" wire:key="to-option-{{ $option->id }}">{{ $option->name }} ({{ $option->currency->value }})</x-select.option>
                            @endforeach
                        </x-select.group>
                    @endforeach
                </x-select>
                <flux:error name="transfer.to_id" />
            @else
                <flux:input label="From" :value="$transferFrom === null ? '' : $transferFrom->name.' ('.$transferFrom->currency->value.')'" disabled />
                <flux:input label="To" :value="$transferTo === null ? '' : $transferTo->name.' ('.$transferTo->currency->value.')'" disabled />
            @endif

            @if ($transferFrom !== null && $transferTo !== null && $transferFrom->currency !== $transferTo->currency)
                <flux:input wire:model="transfer.amount_out" :label="'Amount sent ('.$transferFrom->currency->value.')'" inputmode="decimal" autocomplete="off" required />
                <flux:input wire:model="transfer.amount_in" :label="'Amount received ('.$transferTo->currency->value.')'" description="As the receiving account shows it, after any exchange and fees." inputmode="decimal" autocomplete="off" required />
            @else
                <flux:input wire:model="transfer.amount_out" :label="$transferFrom === null ? 'Amount' : 'Amount ('.$transferFrom->currency->value.')'" inputmode="decimal" autocomplete="off" required />
            @endif

            <flux:input wire:model="transfer.occurred_on" label="Date" type="date" :max="$today" required />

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
