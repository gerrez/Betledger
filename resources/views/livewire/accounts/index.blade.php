<div>
    <div class="mb-5 flex items-start justify-between gap-4">
        <x-page-heading title="Accounts" description="Your bookmakers, wallets and virtual accounts, their currency and exchange rate." class="mb-0" />

        <flux:button variant="primary" icon="plus" wire:click="create" class="shrink-0">Add</flux:button>
    </div>

    @if ($offerFirstBet)
        <flux:callout variant="success" icon="check-circle" class="mb-5" heading="Bookmaker added">
            <flux:callout.text>Next, record a bet you placed there.</flux:callout.text>

            <x-slot name="actions">
                <flux:button :href="route('bets.create')" wire:navigate variant="primary" size="sm" icon="plus">Record your first bet</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    @if ($groups === [])
        <section class="rounded-[20px] border border-line bg-surface p-5">
            <p class="text-[15px] font-medium">No accounts yet</p>
            <p class="mt-1 text-sm text-muted">Add the bookmakers you bet with. Every bet you record is placed at one of them. Wallets and virtual accounts hold money but no bets.</p>
        </section>
    @else
        <div class="flex flex-col gap-6">
            @foreach ($groups as $group)
                <section wire:key="group-{{ $group['type']->value }}" aria-labelledby="group-{{ $group['type']->value }}">
                    <h2 id="group-{{ $group['type']->value }}" class="mb-2 text-sm font-medium text-muted">{{ $group['type']->pluralLabel() }}</h2>

                    <ul class="divide-y divide-line overflow-hidden rounded-[20px] border border-line bg-surface">
                        @foreach ($group['items'] as $account)
                            <li wire:key="account-{{ $account->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2 text-[15px] font-medium">
                                        <span class="truncate @if (! $account->is_active) text-muted @endif">{{ $account->name }}</span>

                                        @unless ($account->is_active)
                                            <flux:badge size="sm">Inactive</flux:badge>
                                        @endunless

                                        @unless ($account->counts_in_total)
                                            <flux:badge size="sm">Not in total</flux:badge>
                                        @endunless
                                    </div>

                                    <p class="mt-0.5 text-sm text-muted tabular-nums">
                                        @if ($account->currency === $baseCurrency)
                                            {{ $account->currency->value }} · base currency
                                        @else
                                            1 {{ $account->currency->value }} = {{ $account->formattedExchangeRate() }} {{ $baseCurrency->value }}
                                        @endif
                                    </p>

                                    @if ($account->rate_updated_on !== null && $account->currency !== $baseCurrency)
                                        <p class="text-sm text-muted">ECB rate of {{ $account->rate_updated_on->format('j M Y') }}</p>
                                    @endif
                                </div>

                                <div class="flex items-center gap-2">
                                    <flux:button size="sm" wire:click="edit({{ $account->id }})">Edit</flux:button>

                                    @if ($account->is_active)
                                        <flux:button size="sm" variant="ghost" wire:click="deactivate({{ $account->id }})">Deactivate</flux:button>
                                    @else
                                        <flux:button size="sm" variant="ghost" wire:click="reactivate({{ $account->id }})">Reactivate</flux:button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        <p class="mt-3 text-sm text-muted">Inactive bookmakers are hidden when you record a bet, but their bets stay in your history and statistics. Accounts marked “Not in total” keep their own balance but are left out of your total balance.</p>

        <p class="mt-3 text-sm text-muted">
            Record deposits, withdrawals and transfers, and see the balance of each account, on the
            <flux:link :href="route('bankroll.index')" wire:navigate>Bankroll</flux:link> page.
        </p>
    @endif

    <flux:modal wire:model.self="showForm" class="w-full md:w-[28rem]">
        <form wire:submit="save" novalidate class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? 'Add account' : 'Edit account' }}</flux:heading>

            @if ($typeLocked)
                <flux:input
                    label="Type"
                    :value="\App\Domain\AccountType::Bookmaker->label()"
                    disabled
                    description="It stays a bookmaker while it has bets. Recently deleted bets count too, until they are deleted for good."
                />
                <flux:error name="type" />
            @else
                <flux:radio.group wire:model.live="type" label="Type">
                    @foreach ($types as $option)
                        <flux:radio :value="$option->value" :label="$option->label()" :description="$option->description()" />
                    @endforeach
                </flux:radio.group>
            @endif

            <flux:input wire:model="name" label="Name" required autocomplete="off" />

            @if ($currencyLocked)
                <flux:input
                    label="Currency"
                    :value="$currencyLabel"
                    disabled
                    description="It can’t change once the account has bets, transactions or transfers: they are amounts in this currency. Recently deleted bets count too, until they are deleted for good."
                />
                <flux:error name="currency" />
            @else
                <x-select wire:model.live="currency" label="Currency">
                    @foreach ($currencies as $option)
                        <x-select.option :value="$option->value">{{ $option->label() }}</x-select.option>
                    @endforeach
                </x-select>
            @endif

            @if ($currency === $baseCurrency->value)
                <flux:input
                    label="Exchange rate"
                    value="1"
                    disabled
                    description="This is your base currency, so the rate is always 1."
                />
            @else
                <flux:input
                    wire:model="exchange_rate"
                    label="Exchange rate"
                    inputmode="decimal"
                    autocomplete="off"
                    required
                    :description="'How many '.$baseCurrency->value.' you get for 1 '.$currency.'. Bets copy the rate when you save them, so changing it later does not rewrite old bets.'"
                />

                <flux:checkbox
                    wire:model="rate_updates_automatically"
                    label="Update rate automatically"
                    description="Once a day the European Central Bank’s rate replaces the one above, also one you typed. Untick it to keep your own rate."
                />
            @endif

            <flux:checkbox
                wire:model="counts_in_total"
                label="Counts in total balance"
                description="Untick it for money that is already counted in another account, like a virtual account that splits up a bookmaker’s balance. Its own balance is still shown."
            />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
